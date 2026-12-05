<?php

namespace App\Notifications;

use App\Jobs\AutoCancelUnconfirmedAppointmentJob;
use App\Models\Appointment;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Asks the client to pay for their next repeat visit, or tells them it was dropped because they didn't.
 */
class BookingPaymentDueNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsWebPush;
    use RespectsNotificationPreferences;

    public function __construct(public Appointment $appointment, public bool $isExpired = false) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->bookingChannels($notifiable);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($data['title'])
            ->greeting('Hi '.$notifiable->name.',')
            ->line($data['message'])
            ->action($this->isExpired ? 'View booking' : 'Pay now', url($data['action_url']));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $businessName = $this->appointment->provider?->businessProfile?->business_name ?? $this->appointment->provider?->name;
        $visit = $this->appointment->services->pluck('name')->join(', ').' at '.$businessName.' on '.$this->appointment->start_time->format('l j F, g:i A');
        $payBy = $this->appointment->start_time->copy()->subHours(AutoCancelUnconfirmedAppointmentJob::UNPAID_HOURS_BEFORE_START);

        return [
            'title' => $this->isExpired ? 'Your repeat visit was cancelled' : 'Pay to keep your next visit',
            'message' => $this->isExpired
                ? "{$visit} wasn’t paid for in time, so the slot was released. You weren’t charged."
                : "Your next visit is reserved: {$visit}. Pay ₦".number_format((float) $this->appointment->price).' by '.$payBy->format('l j F, g:i A').' to keep it.',
            'action_url' => '/my-bookings/'.$this->appointment->id,
            'type' => $this->isExpired ? 'booking_payment_expired' : 'booking_payment_due',
        ];
    }
}
