<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ProviderBankAccount;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\PaystackService;
use App\Services\WithdrawalService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WithdrawalController extends Controller
{
    protected PaystackService $paystack;

    public function __construct(PaystackService $paystack)
    {
        $this->paystack = $paystack;
    }

    public function index()
    {
        abort_unless(config('features.online_payments'), 404);

        $user = auth()->user();
        $wallet = Wallet::firstOrCreate(['user_id' => $user->id]);

        // Pending earnings = money held by clients for this provider's active appointments
        $pendingEarnings = (float) Appointment::where('provider_id', $user->id)
            ->whereIn('status', ['pending', 'confirmed', 'pending_completion'])
            ->where('escrow_status', 'held')
            ->sum('escrow_amount');

        $bankAccount = ProviderBankAccount::where('user_id', $user->id)->first();

        $withdrawals = WalletTransaction::where('user_id', $user->id)
            ->where('type', 'withdrawal')
            ->latest()
            ->paginate(20);

        // Get banks list
        $paymentProvider = config('services.payengine.provider');
        $banksResponse = $paymentProvider === 'payengine'
            ? ['success' => true, 'data' => []]
            : $this->paystack->getBanks();
        $banks = $banksResponse['success'] ? $banksResponse['data'] : [];

        return Inertia::render('provider/wallet/withdraw', [
            'wallet' => [
                'balance' => (float) $wallet->balance,
                'escrow_balance' => (float) $wallet->escrow_balance,
                'available_balance' => (float) $wallet->available_balance,
                'pending_earnings' => $pendingEarnings,
            ],
            'bankAccount' => $bankAccount ? [
                'recipient_code' => $bankAccount->recipient_code,
                'bank_name' => $bankAccount->bank_name,
                'account_name' => $bankAccount->account_name,
                'account_number_masked' => strlen($bankAccount->account_number) >= 4 ? '****'.substr($bankAccount->account_number, -4) : null,
            ] : null,
            'withdrawals' => $withdrawals->through(function ($transaction) {
                return [
                    'id' => $transaction->id,
                    'amount' => abs($transaction->amount),
                    'status' => $transaction->status,
                    'description' => $transaction->description,
                    'created_at' => $transaction->created_at->format('M d, Y g:i A'),
                    'reference' => $transaction->reference,
                    'metadata' => $transaction->metadata,
                ];
            }),
            'banks' => $banks,
            'paymentProvider' => $paymentProvider,
            'payengineWallet' => [
                'is_configured' => (bool) $wallet->payengine_wallet_id,
                'account_number' => $wallet->payengine_account_number,
            ],
        ]);
    }

    public function createRecipient(Request $request)
    {
        abort_unless(config('features.online_payments'), 404);
        abort_unless(config('services.payengine.provider') !== 'payengine', 404);

        $request->validate([
            'account_number' => 'required|string|size:10',
            'bank_code' => 'required|string',
            'account_name' => 'required|string|max:255',
            'bank_name' => 'required|string|max:255',
        ]);

        $user = auth()->user();

        try {
            $response = $this->paystack->createTransferRecipient([
                'type' => 'nuban',
                'name' => $request->account_name,
                'account_number' => $request->account_number,
                'bank_code' => $request->bank_code,
                'currency' => 'NGN',
            ]);

            if (! $response['success']) {
                return back()->with('error-toast', $response['message'] ?? 'Failed to create recipient');
            }

            $recipientCode = $response['data']['recipient_code'];

            ProviderBankAccount::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'recipient_code' => $recipientCode,
                    'bank_code' => $request->bank_code,
                    'bank_name' => $request->bank_name,
                    'account_number' => $request->account_number,
                    'account_name' => $request->account_name,
                ]
            );

            return redirect()->route('wallet.withdraw.index')
                ->with('success-toast', 'Bank account saved successfully');
        } catch (\Exception $e) {
            return back()->with('error-toast', 'Failed to add bank account: '.$e->getMessage());
        }
    }

    public function withdraw(Request $request, WithdrawalService $withdrawals)
    {
        abort_unless(config('features.online_payments'), 404);
        abort_unless(config('services.payengine.provider') !== 'payengine', 404);

        $validated = $request->validate([
            'amount' => 'required|numeric|min:100|max:10000000',
        ]);

        // Only ever pay out to the bank account on file, never to one named in the request.
        $bankAccount = ProviderBankAccount::where('user_id', $request->user()->id)->first();

        if (! $bankAccount) {
            return back()->with('error-toast', 'Add your bank account before you withdraw.');
        }

        $error = $withdrawals->withdraw($request->user(), [
            'amount' => $validated['amount'],
            ...$bankAccount->only(['recipient_code', 'account_name', 'bank_name']),
        ]);

        return $error
            ? back()->with('error-toast', $error)
            : back()->with('success-toast', 'Withdrawal initiated successfully. It will be processed shortly.');
    }
}
