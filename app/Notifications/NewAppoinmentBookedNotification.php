<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewAppoinmentBookedNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsWebPush;
    use RespectsNotificationPreferences;

    /**
     * Create a new notification instance.
     */
    public function __construct(public Appointment $appointment)
    {
        //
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
        $appointment = $this->appointment->load(['client', 'services']);

        return (new MailMessage)
            ->subject('New Booking Request - '.config('app.name'))
            ->markdown('emails.provider.new-appointment-booked', compact('appointment'));
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $serviceNames = $this->appointment->services
            ->pluck('name')
            ->join(', ');

        return [
            'title' => 'New booking request',
            'message' => $this->appointment->client->name.' wants to book '.$serviceNames.' on '.$this->appointment->start_time->format('D j M, g:i a').'.',
            'action_url' => '/schedule/appointments',
            'type' => 'new_appointment',
        ];
    }
}
