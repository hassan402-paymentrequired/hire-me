<?php

namespace App\Jobs;

use App\Models\BookingRefund;
use App\Services\PaystackService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendBookingRefundJob implements ShouldQueue
{
    use Queueable;

    /**
     * Never retried blindly: Paystack has no way to spot a repeated refund, so a retry could pay twice.
     */
    public int $tries = 1;

    public function __construct(public BookingRefund $refund) {}

    public function handle(PaystackService $paystack): void
    {
        // Claiming the row first means a duplicate job can't send the same refund again.
        $claimed = BookingRefund::whereKey($this->refund->id)
            ->whereIn('status', [BookingRefund::STATUS_PENDING, BookingRefund::STATUS_FAILED])
            ->update(['status' => BookingRefund::STATUS_PROCESSING, 'attempts' => $this->refund->attempts + 1]);

        if (! $claimed) {
            return;
        }

        $this->refund->refresh();
        $result = $paystack->refundTransaction(
            $this->refund->payment->reference,
            (float) $this->refund->amount,
            $this->refund->reason,
        );

        if ($result['success']) {
            return;
        }

        $this->refund->update([
            'status' => $result['retryable'] ? BookingRefund::STATUS_FAILED : BookingRefund::STATUS_NEEDS_REVIEW,
            'failure_reason' => $result['message'],
        ]);
        $this->logProblem($result['message']);
    }

    public function failed(?Throwable $exception): void
    {
        $this->refund->update([
            'status' => BookingRefund::STATUS_NEEDS_REVIEW,
            'failure_reason' => $exception?->getMessage(),
        ]);
        $this->logProblem($exception?->getMessage());
    }

    private function logProblem(?string $message): void
    {
        Log::error('Booking refund was not sent', [
            'refund_id' => $this->refund->id,
            'status' => $this->refund->status,
            'reason' => $message,
        ]);
    }
}
