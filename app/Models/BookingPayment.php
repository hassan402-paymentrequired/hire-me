<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One card or bank transfer charge a client made for a booking.
 */
class BookingPayment extends Model
{
    /** @use HasFactory<\Database\Factories\BookingPaymentFactory> */
    use HasFactory, HasUlids;

    /** Pays for a booking that is created once the money arrives. */
    public const PURPOSE_BOOKING = 'booking';

    /** Pays the extra cost of changes to an existing booking. */
    public const PURPOSE_UPDATE = 'update';

    /** Pays for a visit that already exists but is unpaid, e.g. the next one in a series. */
    public const PURPOSE_VISIT = 'visit';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    protected $fillable = [
        'user_id',
        'appointment_id',
        'reference',
        'purpose',
        'amount',
        'refunded_amount',
        'status',
        'payload',
        'paid_at',
        'applied_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'refunded_amount' => 0,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'payload' => 'array',
            'paid_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(BookingRefund::class);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    /**
     * The payment has either been put towards a booking or sent back.
     */
    public function isSettled(): bool
    {
        return $this->applied_at !== null || (float) $this->refunded_amount > 0;
    }

    public function refundableAmount(): float
    {
        return round((float) $this->amount - (float) $this->refunded_amount, 2);
    }
}
