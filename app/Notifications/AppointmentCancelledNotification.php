<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Models\User;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class AppointmentCancelledNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsWebPush;
    use RespectsNotificationPreferences;

    public Appointment $appointment;

    public string $cancelledBy;

    public Collection $similarProviders;

    public function __construct(Appointment $appointment, string $cancelledBy)
    {
        $this->appointment = $appointment->load(['client', 'provider.businessProfile', 'services']);
        $this->cancelledBy = $cancelledBy;

        // Only suggest alternatives when the provider cancelled — not the client
        $this->similarProviders = $cancelledBy === 'provider'
            ? $this->findSimilarProviders()
            : collect();
    }

    /**
     * Find up to 5 active providers offering at least one of the same service categories,
     * excluding the provider who cancelled.
     */
    private function findSimilarProviders(): Collection
    {
        $categoryIds = $this->appointment->services
            ->pluck('category_id')
            ->filter()
            ->unique();

        if ($categoryIds->isEmpty()) {
            return collect();
        }

        return User::query()
            ->with([
                'services' => fn ($q) => $q->whereIn('category_id', $categoryIds)->limit(3),
                'businessProfile',
            ])
            ->whereHas('services', fn ($q) => $q->whereIn('category_id', $categoryIds))
            ->where('id', '!=', $this->appointment->provider_id)
            ->where('is_verified', true)
            ->whereHas('businessProfile', fn ($q) => $q->where('is_demo', false))
            ->inRandomOrder()
            ->limit(5)
            ->get()
            ->filter(fn ($b) => $b->services->isNotEmpty());
    }

    public function via(object $notifiable): array
    {
        return $this->bookingChannels($notifiable);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Appointment Cancelled — '.config('app.name'))
            ->view('emails.appointment-cancelled', [
                'appointment' => $this->appointment,
                'recipientName' => $notifiable->name,
                'cancelledBy' => $this->cancelledBy,
                'similarProviders' => $this->similarProviders,
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $serviceNames = $this->appointment->services
            ->pluck('name')
            ->join(', ');

        $isForClient = $notifiable->id === $this->appointment->client_id;
        $businessName = $this->appointment->provider->businessProfile?->business_name ?? $this->appointment->provider->name;
        $canceller = $this->cancelledBy === 'client' ? $this->appointment->client?->name : $businessName;
        $when = $this->appointment->start_time->format('D j M, g:i a');

        return [
            'title' => 'Booking cancelled',
            'message' => "{$canceller} cancelled the {$serviceNames} booking for {$when}.",
            'action_url' => ($isForClient ? '/my-bookings/' : '/provider/appointments/').$this->appointment->id,
            'type' => 'appointment_cancelled',
        ];
    }
}
