<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProviderTrialEndingSoonNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $daysRemaining,
        public float $cheapestPlanPrice,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = $this->daysRemaining === 1 ? '1 day' : "{$this->daysRemaining} days";

        return (new MailMessage)
            ->subject("Your Proxideck free trial ends in {$days}")
            ->greeting("Hi {$notifiable->name},")
            ->line("Your free trial ends in {$days}.")
            ->line('After that, clients won’t be able to find or book you on Proxideck until you pick a plan. Your existing bookings stay as they are.')
            ->line('Plans start from ₦'.number_format($this->cheapestPlanPrice).' a month, with no commission on your bookings.')
            ->action('Pick a plan', route('business.billing'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $days = $this->daysRemaining === 1 ? '1 day' : "{$this->daysRemaining} days";

        return [
            'days_remaining' => $this->daysRemaining,
            'message' => "Your free trial ends in {$days}. Pick a plan to keep taking bookings.",
            'link' => '/business/billing',
        ];
    }
}
