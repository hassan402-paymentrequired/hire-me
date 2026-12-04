<?php

namespace App\Services;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pays a wallet balance out to a bank account.
 */
class WithdrawalService
{
    public function __construct(private PaystackService $paystack) {}

    /**
     * Returns an error message for the user, or null when the withdrawal is on its way.
     *
     * @param  array{amount: numeric, recipient_code: string, account_name: string, bank_name: string}  $details
     */
    public function withdraw(User $user, array $details): ?string
    {
        $amount = round((float) $details['amount'], 2);

        // The money leaves the balance before Paystack is called, so a second request can't spend it again.
        $transaction = DB::transaction(fn (): ?WalletTransaction => $this->reserve($user, $amount, $details));

        if (! $transaction) {
            return 'Insufficient balance';
        }

        try {
            $response = $this->paystack->initiateTransfer([
                'amount' => $amount,
                'recipient_code' => $details['recipient_code'],
                'reason' => "Withdrawal to {$details['bank_name']}",
                'reference' => $transaction->reference,
            ]);
        } catch (Throwable $exception) {
            // Paystack may still have received it, so it stays pending until the webhook says what happened.
            report($exception);

            return null;
        }

        if (! $response['success']) {
            $this->fail($transaction, $response['message'] ?? 'Transfer was refused');

            return $response['message'] ?? 'Failed to initiate withdrawal';
        }

        $status = strtolower((string) ($response['data']['status'] ?? ''));

        if ($status === 'otp') {
            $this->fail($transaction, 'Transfer requires Paystack OTP confirmation');

            return 'This transfer requires a Paystack OTP/PIN. Disable transfer OTP in your Paystack dashboard for automated withdrawals, then try again.';
        }

        $transaction->update([
            'metadata' => array_merge($transaction->metadata ?? [], [
                'paystack_transfer_code' => $response['data']['transfer_code'] ?? null,
                'paystack_status' => $status ?: 'pending',
            ]),
        ]);

        return null;
    }

    /**
     * Puts the money back once, however many times a failure is reported.
     */
    public function fail(WalletTransaction $transaction, string $reason): void
    {
        DB::transaction(function () use ($transaction, $reason): void {
            $wallet = Wallet::lockFor($transaction->user_id);
            $locked = WalletTransaction::lockForUpdate()->findOrFail($transaction->id);

            if ($locked->status !== WalletTransaction::STATUS_PENDING) {
                return;
            }

            $wallet->balance += abs($locked->amount);
            $wallet->save();

            $locked->update([
                'status' => WalletTransaction::STATUS_FAILED,
                'balance_after' => $wallet->balance,
                'metadata' => array_merge($locked->metadata ?? [], [
                    'failure_reason' => $reason,
                    'failed_at' => now()->toIso8601String(),
                ]),
            ]);
        });
    }

    /**
     * @param  array{recipient_code: string, account_name: string, bank_name: string}  $details
     */
    private function reserve(User $user, float $amount, array $details): ?WalletTransaction
    {
        $wallet = Wallet::lockFor($user->id);

        if ($wallet->available_balance < $amount) {
            return null;
        }

        $balanceBefore = $wallet->balance;
        $wallet->balance -= $amount;
        $wallet->save();

        return WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'user_id' => $user->id,
            'type' => WalletTransaction::TYPE_WITHDRAWAL,
            'amount' => -$amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $wallet->balance,
            'status' => WalletTransaction::STATUS_PENDING,
            'description' => "Withdrawal to {$details['bank_name']} - {$details['account_name']}",
            'reference' => 'wdr_'.strtolower((string) Str::ulid()),
            'metadata' => [
                'recipient_code' => $details['recipient_code'],
                'account_name' => $details['account_name'],
                'bank_name' => $details['bank_name'],
            ],
        ]);
    }
}
