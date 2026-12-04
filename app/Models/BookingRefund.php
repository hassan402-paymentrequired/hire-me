<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money going back to the card or bank account a booking was paid from.
 */
class BookingRefund extends Model
{
    use HasUlids;

    /** Waiting to be sent to Paystack. */
    public const STATUS_PENDING = 'pending';

    /** Handed to Paystack, waiting for the bank. */
    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PROCESSED = 'processed';

    /** Paystack refused it, so it is safe to try again. */
    public const STATUS_FAILED = 'failed';

    /** We can't tell whether the money moved, so a person has to check before anything is resent. */
    public const STATUS_NEEDS_REVIEW = 'needs_review';

    protected $fillable = [
        'booking_payment_id',
        'amount',
        'status',
        'reason',
        'attempts',
        'failure_reason',
        'processed_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'attempts' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(BookingPayment::class, 'booking_payment_id');
    }
}
