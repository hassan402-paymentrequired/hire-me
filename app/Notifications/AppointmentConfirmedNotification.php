<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsWebPush;
    use RespectsNotificationPreferences;

    public Appointment $appointment;

    /**
     * Create a new notification instance.
     */
    public function __construct(Appointment $appointment)
    {
        $this->appointment = $appointment->load(['provider.businessProfile', 'services']);

    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->bookingChannels($notifiable);
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Appointment Confirmed! - '.' - '.$this->appointment->service->name.' - '.config('app.name'))
            ->view('emails.client.appointment-confirmed', ['appointment' => $this->appointment]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $businessName = $this->appointment->provider->businessProfile?->business_name ?? $this->appointment->provider->name;
        $serviceNames = $this->appointment->services->pluck('name')->join(', ') ?: $this->appointment->service->name;

        return [
            'title' => 'Your booking is confirmed',
            'message' => "{$businessName} accepted your {$serviceNames} booking for {$this->appointment->start_time->format('D j M, g:i a')}.",
            'action_url' => '/my-bookings/'.$this->appointment->id,
            'type' => 'appointment_confirmed',
        ];
    }
}
