<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A chat message between the client and the business about one booking.
 */
class BookingMessage extends Model
{
    /** @use HasFactory<\Database\Factories\BookingMessageFactory> */
    use HasFactory;

    protected $fillable = [
        'appointment_id',
        'user_id',
        'body',
    ];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The latest messages on a booking, oldest first, as seen by one side of the chat.
     *
     * @return array<int, array{id: int, body: string, sender: string, is_mine: bool, sent_at: string}>
     */
    public static function threadFor(Appointment $appointment, bool $viewerIsClient): array
    {
        return self::query()
            ->whereBelongsTo($appointment)
            ->with('user:id,name')
            ->latest('id')
            ->limit(200)
            ->get()
            ->reverse()
            ->map(fn (self $message): array => [
                'id' => $message->id,
                'body' => $message->body,
                'sender' => $message->user->name,
                'is_mine' => ($message->user_id === $appointment->client_id) === $viewerIsClient,
                'sent_at' => $message->created_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
