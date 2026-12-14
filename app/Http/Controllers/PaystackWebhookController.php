<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Client\AppointmentController;
use App\Models\BookingPayment;
use App\Models\BookingRefund;
use App\Models\WalletTransaction;
use App\Services\BookingCheckoutService;
use App\Services\PaystackService;
use App\Services\ProviderSubscriptionCheckoutService;
use App\Services\WithdrawalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaystackWebhookController extends Controller
{
    protected PaystackService $paystack;

    public function __construct(PaystackService $paystack)
    {
        $this->paystack = $paystack;
    }

    /**
     * Handle Paystack webhook
     */
    public function handleWebhook(Request $request)
    {
        $signature = $request->header('X-Paystack-Signature');
        $payload = $request->getContent();

        if (! $this->verifySignature($signature, $payload)) {
            Log::warning('Invalid Paystack webhook signature', [
                'event' => $request->input('event'),
            ]);

            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $event = $request->input('event');
        $data = $request->input('data');

        if (! is_array($data)) {
            Log::warning('Malformed Paystack webhook payload', [
                'event' => $event,
            ]);

            return response()->json(['error' => 'Malformed payload'], 422);
        }

        Log::info('Received Paystack webhook', [
            'event' => $event,
            'reference' => $data['reference'] ?? null,
        ]);

        try {
            switch ($event) {
                case 'charge.success':
                    $this->handleChargeSuccess($data);
                    break;
                case 'transfer.success':
                    $this->handleTransferSuccess($data);
                    break;
                case 'transfer.failed':
                case 'transfer.reversed':
                    $this->handleTransferFailed($data);
                    break;
                case 'refund.processed':
                    $this->updateRefund($data, BookingRefund::STATUS_PROCESSED);
                    break;
                case 'refund.failed':
                    $this->updateRefund($data, BookingRefund::STATUS_NEEDS_REVIEW);
                    break;
                default:
                    Log::info('Unhandled Paystack webhook event', ['event' => $event]);
            }

            return response()->json(['status' => 'success']);
        } catch (\Exception $e) {
            Log::error('Paystack webhook error', [
                'event' => $event,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['error' => 'Webhook processing failed'], 500);
        }
    }

    /**
     * Handle successful charge (top-up)
     */
    protected function handleChargeSuccess(array $data)
    {
        $reference = $data['reference'];
        $metadata = $data['metadata'] ?? [];

        if (($metadata['type'] ?? null) === ProviderSubscriptionCheckoutService::METADATA_TYPE) {
            app(ProviderSubscriptionCheckoutService::class)->confirm($reference);

            return;
        }

        if (($metadata['type'] ?? null) === BookingCheckoutService::METADATA_TYPE && isset($metadata['user_id'])) {
            $this->settleBookingPayment($metadata['user_id'], $reference, $data['amount'] / 100);

            return;
        }

        // Only process wallet top-ups
        if (($metadata['type'] ?? null) !== 'wallet_topup') {
            return;
        }

        $transaction = WalletTransaction::where('reference', $reference)
            ->where('type', 'deposit')
            ->where('status', 'pending')
            ->first();

        if (! $transaction) {
            Log::warning('Transaction not found for Paystack webhook', ['reference' => $reference]);

            return;
        }

        // Check if already processed (idempotency)
        if ($transaction->status === 'completed') {
            Log::info('Transaction already processed', ['reference' => $reference]);

            return;
        }

        DB::beginTransaction();
        try {
            $wallet = $transaction->wallet;
            $amount = $data['amount'] / 100; // Convert from kobo

            $wallet->deposit(
                $amount,
                $reference,
                'Wallet top-up via Paystack',
                ['paystack_reference' => $reference, 'webhook' => true]
            );

            $transaction->update([
                'status' => 'completed',
                'balance_after' => $wallet->balance,
            ]);

            DB::commit();
            Log::info('Wallet credited via webhook', [
                'reference' => $reference,
                'amount' => $amount,
                'wallet_id' => $wallet->id,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Webhook wallet credit error', [
                'reference' => $reference,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Places the booking even if the client closed the page before Paystack sent them back.
     */
    private function settleBookingPayment(string $userId, string $reference, float $amount): void
    {
        $checkouts = app(BookingCheckoutService::class);
        $payment = BookingPayment::where('reference', $reference)->first();

        if (! $payment) {
            $checkouts->creditWallet($userId, $reference, $amount);

            return;
        }

        $checkouts->settleOnce($payment, function () use ($checkouts, $payment, $amount): void {
            $payment->refresh();
            $checkouts->markPaid($payment, $amount);

            auth()->onceUsingId($payment->user_id);
            app(AppointmentController::class)->settlePayment($payment);
        });
    }

    private function updateRefund(array $data, string $status): void
    {
        $refund = BookingRefund::whereRelation('payment', 'reference', $data['transaction_reference'] ?? null)
            ->where('amount', $data['amount'] / 100)
            ->whereIn('status', [BookingRefund::STATUS_PROCESSING, BookingRefund::STATUS_NEEDS_REVIEW])
            ->oldest()
            ->first();

        if (! $refund) {
            Log::warning('Refund not found for Paystack webhook', ['reference' => $data['transaction_reference'] ?? null]);

            return;
        }

        $refund->update([
            'status' => $status,
            'processed_at' => $status === BookingRefund::STATUS_PROCESSED ? now() : null,
        ]);

        if ($status === BookingRefund::STATUS_NEEDS_REVIEW) {
            Log::error('Paystack could not complete a booking refund', ['refund_id' => $refund->id]);
        }
    }

    /**
     * Handle successful transfer (withdrawal)
     */
    protected function handleTransferSuccess(array $data)
    {
        $reference = $data['reference'];

        $transaction = WalletTransaction::where('reference', $reference)
            ->where('type', 'withdrawal')
            ->where('status', 'pending')
            ->first();

        if (! $transaction) {
            Log::warning('Withdrawal transaction not found', ['reference' => $reference]);

            return;
        }

        $transaction->update([
            'status' => 'completed',
            'metadata' => array_merge($transaction->metadata ?? [], [
                'paystack_transfer_code' => $data['transfer_code'] ?? null,
                'completed_at' => now()->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Handle failed transfer (withdrawal)
     */
    protected function handleTransferFailed(array $data)
    {
        $reference = $data['reference'];

        $transaction = WalletTransaction::where('reference', $reference)
            ->where('type', 'withdrawal')
            ->first();

        if ($transaction) {
            app(WithdrawalService::class)->fail($transaction, $data['gateway_response'] ?? 'Transfer failed');
        }
    }

    /**
     * Handle Paystack callback (redirect after payment)
     */
    public function handleCallback(Request $request)
    {
        $reference = $request->query('reference');

        Log::info('Handling Paystack callback', ['reference' => $reference]);

        if (! $reference) {
            return redirect()->route('wallet.index')
                ->with('error-toast', 'Invalid payment reference');
        }

        // Verify transaction
        $verification = $this->paystack->verifyTransaction($reference);

        if ($verification['success'] && $verification['status'] === 'success') {
            // Check if transaction exists and is still pending (webhook might not have processed yet)
            $transaction = WalletTransaction::where('reference', $reference)
                ->where('type', 'deposit')
                ->first();

            if ($transaction && $transaction->status === 'pending') {
                // Credit wallet as fallback if webhook hasn't processed
                DB::beginTransaction();
                try {
                    $wallet = $transaction->wallet;
                    $amount = $verification['amount'] / 100; // Convert from kobo

                    // Update wallet balance directly (don't create new transaction)
                    $balanceBefore = $wallet->balance;
                    $wallet->balance += $amount;
                    $wallet->save();

                    // Update existing transaction instead of creating new one
                    $transaction->update([
                        'status' => 'completed',
                        'balance_before' => $balanceBefore,
                        'balance_after' => $wallet->balance,
                        'metadata' => array_merge($transaction->metadata ?? [], [
                            'paystack_reference' => $reference,
                            'callback' => true,
                        ]),
                    ]);

                    DB::commit();
                } catch (\Exception $e) {
                    DB::rollBack();
                    Log::error('Callback wallet credit error', [
                        'reference' => $reference,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return redirect()->route('wallet.index')
                ->with('success-toast', 'Payment successful! Your wallet has been topped up.');
        }

        return redirect()->route('wallet.index')
            ->with('error-toast', 'Payment verification failed. Please contact support if payment was deducted.');
    }

    /**
     * Verify webhook signature
     */
    protected function verifySignature(?string $signature, string $payload): bool
    {
        if (! $signature) {
            return false;
        }

        $secretKey = config('services.paystack.secret_key');
        if (! $secretKey) {
            Log::error('Paystack secret key missing while verifying webhook signature');

            return false;
        }

        $expectedSignature = hash_hmac('sha512', $payload, $secretKey);

        return hash_equals($expectedSignature, $signature);
    }
}
