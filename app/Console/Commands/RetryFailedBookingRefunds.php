<?php

namespace App\Console\Commands;

use App\Jobs\SendBookingRefundJob;
use App\Models\BookingRefund;
use Illuminate\Console\Command;

class RetryFailedBookingRefunds extends Command
{
    private const MAX_ATTEMPTS = 48;

    protected $signature = 'app:retry-failed-booking-refunds';

    protected $description = 'Resend refunds Paystack refused, e.g. because the Paystack balance was too low';

    public function handle(): int
    {
        BookingRefund::where('status', BookingRefund::STATUS_FAILED)
            ->where('attempts', '>=', self::MAX_ATTEMPTS)
            ->update(['status' => BookingRefund::STATUS_NEEDS_REVIEW]);

        // Pending ones this old were never picked up by the queue.
        BookingRefund::where('status', BookingRefund::STATUS_FAILED)
            ->orWhere(fn ($query) => $query->where('status', BookingRefund::STATUS_PENDING)->where('created_at', '<=', now()->subHour()))
            ->lazyById()
            ->each(fn (BookingRefund $refund) => SendBookingRefundJob::dispatch($refund));

        return self::SUCCESS;
    }
}
