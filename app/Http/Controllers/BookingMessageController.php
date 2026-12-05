<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Notifications\NewBookingMessageNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

class BookingMessageController extends Controller
{
    /** Further messages from the same side within this time don't send another email. */
    private const EMAIL_GAP_MINUTES = 15;

    public function store(Request $request, Appointment $appointment): RedirectResponse
    {
        $user = $request->user();
        $isClient = $user->id === $appointment->client_id;

        abort_unless($isClient || $user->sharesProviderWorkspaceWith($appointment->provider), 404);

        $validated = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        if ($appointment->status === 'cancelled') {
            return back()->with('error-toast', 'This booking was cancelled, so its chat is closed.');
        }

        $isFollowUp = $appointment->messages()
            ->where('user_id', $isClient ? '=' : '!=', $appointment->client_id)
            ->where('created_at', '>', now()->subMinutes(self::EMAIL_GAP_MINUTES))
            ->exists();

        $message = $appointment->messages()->create([
            'user_id' => $user->id,
            'body' => $validated['body'],
        ]);

        $recipients = $isClient
            ? collect([$appointment->provider, $appointment->teamMember?->user])->filter()->unique('id')
            : collect([$appointment->client])->filter();

        Notification::send($recipients, new NewBookingMessageNotification($message, sendEmail: ! $isFollowUp));

        return back();
    }
}
