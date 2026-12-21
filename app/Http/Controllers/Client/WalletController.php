<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClientBankAccount;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\PaystackService;
use App\Services\WithdrawalService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WalletController extends Controller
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

        $transactions = WalletTransaction::where('user_id', $user->id)
            ->with(['appointment.service:id,name', 'appointment.provider.businessProfile:id,user_id,business_name'])
            ->latest()
            ->paginate(20);

        // Get withdrawals history
        $withdrawals = WalletTransaction::where('user_id', $user->id)
            ->where('type', 'withdrawal')
            ->latest()
            ->paginate(10);

        // Get banks list for withdrawal
        $paymentProvider = config('services.payengine.provider');
        $banksResponse = $paymentProvider === 'payengine'
            ? ['success' => true, 'data' => []]
            : $this->paystack->getBanks();
        $banks = $banksResponse['success'] ? $banksResponse['data'] : [];

        // Get user's saved bank account (one per user)
        $bankAccount = $user->clientBankAccount;

        $heldBookings = Appointment::query()
            ->where('client_id', $user->id)
            ->where('escrow_status', 'held')
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->with(['service:id,name', 'provider.businessProfile:id,user_id,business_name'])
            ->orderBy('start_time')
            ->limit(5)
            ->get();

        return Inertia::render('client/wallet/index', [
            'wallet' => [
                'balance' => (int) $wallet->balance + (int) $wallet->escrow_balance,
                'escrow_balance' => $wallet->escrow_balance,
                'available_balance' => $wallet->balance,
            ],
            'transactions' => $transactions->through(function ($transaction) {
                return [
                    'id' => $transaction->id,
                    'type' => $transaction->type,
                    'amount' => $transaction->amount,
                    'balance_before' => $transaction->balance_before,
                    'balance_after' => $transaction->balance_after,
                    'status' => $transaction->status,
                    'description' => $transaction->description,
                    'created_at' => $transaction->created_at->format('M d, Y g:i A'),
                    'date_label' => $transaction->created_at->format('j M'),
                    'business_name' => $transaction->appointment?->provider?->businessProfile?->business_name,
                    'is_held' => in_array($transaction->type, ['payment_hold', 'escrow_hold'], true)
                        && $transaction->appointment?->escrow_status === 'held',
                    'appointment_id' => $transaction->appointment_id,
                    'reference' => $transaction->reference,
                ];
            }),
            'heldBookings' => $heldBookings->map(fn (Appointment $appointment): array => [
                'id' => $appointment->id,
                'service_name' => $appointment->service?->name ?? 'Booking',
                'business_name' => $appointment->provider?->businessProfile?->business_name ?? $appointment->provider?->name,
                'amount' => (float) $appointment->escrow_amount,
                'month' => $appointment->start_time->format('M'),
                'day' => $appointment->start_time->format('j'),
            ])->values(),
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
            'bankAccount' => $bankAccount ? [
                'recipient_code' => $bankAccount->recipient_code,
                'bank_name' => $bankAccount->bank_name,
                'account_name' => $bankAccount->account_name,
                'account_number_masked' => substr($bankAccount->account_number, -4),
            ] : null,
            'paystackPublicKey' => $paymentProvider === 'payengine' ? '' : $this->paystack->getPublicKey(),
            'paymentProvider' => $paymentProvider,
            'payengineWallet' => [
                'is_configured' => (bool) $wallet->payengine_wallet_id,
                'account_number' => $wallet->payengine_account_number,
                'status' => $wallet->payengine_status,
                'bank_name' => config('services.payengine.partner_bank'),
                'account_name' => 'Proxideck / '.$user->name,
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

            // Create or update - one bank per user
            ClientBankAccount::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'recipient_code' => $recipientCode,
                    'bank_code' => $request->bank_code,
                    'bank_name' => $request->bank_name,
                    'account_number' => $request->account_number,
                    'account_name' => $request->account_name,
                ]
            );

            return redirect()->route('wallet.index')->with('success-toast', 'Bank account saved successfully');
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
            'recipient_code' => 'required|string',
            'account_name' => 'required|string',
            'bank_name' => 'required|string',
        ]);

        $error = $withdrawals->withdraw(auth()->user(), $validated);

        return $error
            ? back()->with('error-toast', $error)
            : back()->with('success-toast', 'Withdrawal initiated successfully. It will be processed shortly.');
    }
}
