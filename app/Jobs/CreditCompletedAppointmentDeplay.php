<?php

namespace App\Jobs;

use App\Models\Appointment;
use App\Services\BookingCheckoutService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CreditCompletedAppointmentDeplay implements ShouldQueue
{
    use Queueable;

    /**
     * Closes finished visits the client said nothing about, and pays the provider for them.
     * The wait gives the client time to report a problem. A reported visit stays put until an admin settles it.
     */
    public function handle(): void
    {
        $checkouts = app(BookingCheckoutService::class);
        $holdHours = (int) config('fees.payout_hold_hours', 24);
        $finished = fn () => Appointment::query()
            ->where('end_time', '<=', now()->subHours($holdHours))
            ->whereDoesntHave('reports', fn ($query) => $query->open());

        $finished()
            ->whereIn('status', ['confirmed', 'pending_completion', 'completed'])
            ->whereNull('payment_released_at')
            ->where('escrow_status', 'held')
            ->eachById(function (Appointment $appointment) use ($checkouts, $holdHours): void {
                if ($checkouts->release($appointment, "Automatic payment release {$holdHours} hours after the appointment")) {
                    $appointment->update(['status' => 'completed']);
                }
            });

        // Paid in person: there is no money to move, the client just never confirmed.
        $finished()
            ->where('status', 'pending_completion')
            ->where('payment_method', 'offline')
            ->eachById(fn (Appointment $appointment) => $appointment->update(['status' => 'completed']));
    }
}
