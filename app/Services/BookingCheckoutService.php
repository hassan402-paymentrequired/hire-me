<?php

namespace App\Services;

use App\Jobs\SendBookingRefundJob;
use App\Models\Appointment;
use App\Models\BookingPayment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Owns the money side of a booking: clients pay per booking by card or bank transfer,
 * the money is held until the visit, then goes to the provider or back where it came from.
 */
class BookingCheckoutService
{
    public const METADATA_TYPE = 'booking_checkout';

    public function __construct(private PaystackService $paystack) {}

    /**
     * Records the payment and returns the Paystack page to send the client to, or null if Paystack is unavailable.
     *
     * @param  array<string, mixed>  $payload
     */
    public function start(User $client, float $amount, string $purpose, array $payload = [], ?Appointment $appointment = null): ?string
    {
        $payment = BookingPayment::create([
            'user_id' => $client->id,
            'appointment_id' => $appointment?->id,
            'reference' => 'BKG_'.Str::ulid(),
            'purpose' => $purpose,
            'amount' => $amount,
            'payload' => $payload,
        ]);

        $response = $this->paystack->initializeTransaction([
            'email' => $client->email,
            'amount' => $amount,
            'reference' => $payment->reference,
            'callback_url' => route('appointments.checkout.callback'),
            'metadata' => [
                'type' => self::METADATA_TYPE,
                'user_id' => $client->id,
            ],
        ]);

        if (! $response['success']) {
            $payment->delete();

            return null;
        }

        return $response['data']['authorization_url'];
    }

    /**
     * Runs the callback for a payment without the browser and the Paystack webhook stepping on each other.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public function settleOnce(BookingPayment $payment, callable $callback): mixed
    {
        return Cache::lock('booking-payment:'.$payment->id, 60)->block(20, $callback);
    }

    public function markPaid(BookingPayment $payment, float $amount): void
    {
        if ($payment->isPaid()) {
            return;
        }

        $payment->update([
            'status' => BookingPayment::STATUS_PAID,
            'amount' => $amount,
            'paid_at' => now(),
        ]);
    }

    /**
     * Holds a paid charge against a booking until the visit is done. Call inside a transaction.
     */
    public function hold(BookingPayment $payment, Appointment $appointment): void
    {
        $amount = (float) $payment->amount;
        $wallet = Wallet::lockFor($appointment->client_id);

        $wallet->deposit($amount, $payment->reference, 'Card payment for booking', [
            'paystack_reference' => $payment->reference,
            'source' => self::METADATA_TYPE,
        ]);
        $hold = $wallet->holdPayment($amount, $appointment, "Payment held for booking {$appointment->reference}");

        $appointment->update([
            'escrow_amount' => (float) $appointment->escrow_amount + $amount,
            'escrow_status' => 'held',
            'escrow_transaction_id' => $hold->id,
        ]);
        $payment->update(['appointment_id' => $appointment->id, 'applied_at' => now()]);
    }

    /**
     * Sends back a charge that never made it onto a booking.
     */
    public function refundUnused(BookingPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason): void {
            $locked = BookingPayment::lockForUpdate()->findOrFail($payment->id);

            if ($locked->isPaid() && ! $locked->isSettled()) {
                $this->refundPayment($locked, $locked->refundableAmount(), $reason);
            }
        });
    }

    /**
     * Ends a held booking payment: the provider keeps the penalty, the client gets the rest back.
     */
    public function refundHeld(Appointment $appointment, string $reason, float $penaltyPercent = 0): void
    {
        DB::transaction(function () use ($appointment, $reason, $penaltyPercent): void {
            $locked = Appointment::lockForUpdate()->findOrFail($appointment->id);
            $held = (float) $locked->escrow_amount;

            if ($locked->escrow_status !== 'held' || $held <= 0) {
                return;
            }

            $penalty = round($held * $penaltyPercent / 100, 2);

            if ($penalty > 0) {
                Wallet::lockFor($locked->client_id)->forfeitEscrow($penalty, $locked, 'Late cancellation penalty');
            }

            $this->returnToClient($locked, round($held - $penalty, 2), $reason);
            $appointment->update(['escrow_status' => $penalty > 0 ? 'forfeited' : 'refunded']);
        });
    }

    /**
     * Gives back part of a held payment while the booking carries on, e.g. when a service is removed.
     */
    public function refundPart(Appointment $appointment, float $amount, string $reason): void
    {
        DB::transaction(function () use ($appointment, $amount, $reason): void {
            $locked = Appointment::lockForUpdate()->findOrFail($appointment->id);
            $amount = min($amount, (float) $locked->escrow_amount);

            if ($locked->escrow_status !== 'held' || $amount <= 0) {
                return;
            }

            $this->returnToClient($locked, $amount, $reason);
            $appointment->update(['escrow_amount' => round((float) $locked->escrow_amount - $amount, 2)]);
        });
    }

    /**
     * Pays the provider for a finished visit. Returns false when there was nothing left to release,
     * or when the booking has been reported and an admin still has to settle it.
     */
    public function release(Appointment $appointment, string $description): bool
    {
        return DB::transaction(function () use ($appointment, $description): bool {
            $locked = Appointment::lockForUpdate()->findOrFail($appointment->id);

            if ($locked->escrow_status !== 'held' || $locked->escrow_amount <= 0 || $locked->hasOpenReport()) {
                return false;
            }

            Wallet::lockFor($locked->client_id)->releaseHeldPayment((float) $locked->escrow_amount, $locked, $description);
            $appointment->update(['escrow_status' => 'released', 'payment_released_at' => now()]);

            return true;
        });
    }

    /**
     * Credits a checkout started before payments were recorded per booking.
     */
    public function creditWallet(string $userId, string $reference, float $amount): void
    {
        Cache::lock('booking-checkout-credit:'.$reference, 10)->block(5, function () use ($userId, $reference, $amount): void {
            if (WalletTransaction::where('reference', $reference)->where('type', 'deposit')->exists()) {
                return;
            }

            Wallet::firstOrCreate(['user_id' => $userId])->deposit(
                $amount,
                $reference,
                'Card payment for booking',
                ['paystack_reference' => $reference, 'source' => self::METADATA_TYPE],
            );
        });
    }

    /**
     * Card payments go back to the card. Anything paid from an old wallet balance goes back there.
     */
    private function returnToClient(Appointment $appointment, float $amount, string $reason): void
    {
        $payments = BookingPayment::where('appointment_id', $appointment->id)
            ->whereNotNull('applied_at')
            ->latest('applied_at')
            ->lockForUpdate()
            ->get();

        $remaining = $amount;
        foreach ($payments as $payment) {
            $share = min($remaining, $payment->refundableAmount());

            if ($share > 0) {
                $this->refundPayment($payment, $share, $reason);
                $remaining = round($remaining - $share, 2);
            }
        }

        $wallet = Wallet::lockFor($appointment->client_id);
        $toCard = round($amount - $remaining, 2);

        if ($toCard > 0) {
            $wallet->refundEscrowToCard($toCard, $appointment, $reason);
        }
        if ($remaining > 0) {
            $wallet->refundEscrow($remaining, $appointment, $reason);
        }
    }

    private function refundPayment(BookingPayment $payment, float $amount, string $reason): void
    {
        $refund = $payment->refunds()->create(['amount' => $amount, 'reason' => $reason]);
        $payment->update(['refunded_amount' => round((float) $payment->refunded_amount + $amount, 2)]);

        SendBookingRefundJob::dispatch($refund)->afterCommit();
    }
}
