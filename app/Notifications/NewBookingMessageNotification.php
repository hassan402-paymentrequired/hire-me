<?php

namespace App\Notifications;

use App\Models\BookingMessage;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class NewBookingMessageNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsWebPush;
    use RespectsNotificationPreferences;

    public function __construct(public BookingMessage $message, public bool $sendEmail = true) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return array_values(array_filter(
            $this->bookingChannels($notifiable),
            fn (string $channel): bool => $this->sendEmail || $channel !== 'mail',
        ));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($data['title'])
            ->greeting('Hi '.$notifiable->name.',')
            ->line($data['message'])
            ->action('Reply', url($data['action_url']));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $appointment = $this->message->appointment;
        $isForClient = $notifiable->id === $appointment->client_id;
        $sender = $isForClient
            ? ($appointment->provider->businessProfile?->business_name ?? $appointment->provider->name)
            : $this->message->user->name;

        return [
            'title' => 'New message from '.$sender,
            'message' => Str::limit($this->message->body, 140),
            'action_url' => ($isForClient ? '/my-bookings/' : '/provider/appointments/').$appointment->id,
            'type' => 'booking_message',
        ];
    }
}
