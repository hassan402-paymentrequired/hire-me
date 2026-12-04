<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    protected $fillable = [
        'appointment_id',
        'user_id',
        'reason',
        'description',
        'resolved_at',
        'resolved_by',
        'action_taken',
        'penalty_applied',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    /**
     * @param  Builder<Report>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /**
     * The other side of the booking from whoever made the report
     */
    public function reportedUser(): ?User
    {
        return $this->user_id === $this->appointment?->client_id
            ? $this->appointment?->provider
            : $this->appointment?->client;
    }

    public function appointment()
    {
        return $this->belongsTo(Appointment::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
