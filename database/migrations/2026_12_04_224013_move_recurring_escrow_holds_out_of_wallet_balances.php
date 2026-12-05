<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Recurring visits used to hold money without taking it out of the balance, unlike every other booking.
        // Take it out now, so "balance" always means money the client can use.
        DB::transaction(function (): void {
            DB::table('appointments')
                ->join('wallet_transactions', 'wallet_transactions.id', '=', 'appointments.escrow_transaction_id')
                ->where('appointments.escrow_status', 'held')
                ->where('wallet_transactions.type', 'escrow_hold')
                ->select('wallet_transactions.id', 'wallet_transactions.wallet_id', 'appointments.escrow_amount')
                ->get()
                ->each(function (object $hold): void {
                    DB::table('wallets')->where('id', $hold->wallet_id)->decrement('balance', (float) $hold->escrow_amount);
                    DB::table('wallet_transactions')->where('id', $hold->id)->update(['type' => 'payment_hold']);
                });
        });
    }

    public function down(): void
    {
        // Balances were corrected, so there is nothing to restore.
    }
};
