<?php

namespace App\Notifications;

use App\Models\Report;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the client and the business how a reported booking was settled.
 */
class ReportResolvedNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsWebPush;
    use RespectsNotificationPreferences;

    /**
     * @param  'none'|'refund'|'release'  $paymentAction
     */
    public function __construct(public Report $report, public string $paymentAction) {}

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
            ->action('View booking', url($data['action_url']));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $appointment = $this->report->appointment;
        $isForClient = $notifiable->id === $appointment->client_id;
        $outcome = match ($this->paymentAction) {
            'refund' => $isForClient
                ? 'Your payment is being refunded to the way you paid.'
                : 'The client’s payment is being refunded.',
            'release' => $isForClient
                ? 'The payment has gone to the business.'
                : 'The payment has been added to your earnings.',
            default => 'The report is now closed.',
        };

        return [
            'title' => 'We’ve reviewed the report on your booking',
            'message' => 'Our team looked into the booking on '.$appointment->start_time->format('l j F, g:i A').'. '.$outcome,
            'action_url' => ($isForClient ? '/my-bookings/' : '/provider/appointments/').$appointment->id,
            'type' => 'report_resolved',
        ];
    }
}
