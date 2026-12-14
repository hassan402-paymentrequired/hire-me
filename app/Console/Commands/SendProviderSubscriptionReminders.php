<?php

namespace App\Console\Commands;

use App\Models\BusinessProfile;
use App\Models\ProviderSubscription;
use App\Models\SubscriptionPlan;
use App\Notifications\ProviderSubscriptionEndingSoonNotification;
use App\Notifications\ProviderTrialEndingSoonNotification;
use App\Support\Subscriptions\SubscriptionFeature;
use Illuminate\Console\Command;

class SendProviderSubscriptionReminders extends Command
{
    protected $signature = 'app:send-provider-subscription-reminders';

    protected $description = 'Send reminders for provider subscriptions that are close to expiry.';

    public function handle(): int
    {
        if (! SubscriptionFeature::enabled()) {
            $this->info('Subscriptions feature is disabled.');

            return self::SUCCESS;
        }

        $days = max(1, (int) config('subscriptions.reminder_days_before_end', 3));
        $start = now()->startOfDay();
        $end = now()->addDays($days)->endOfDay();

        ProviderSubscription::query()
            ->with(['provider', 'plan'])
            ->active()
            ->whereNull('reminder_sent_at')
            ->whereBetween('ends_at', [$start, $end])
            ->chunkById(100, function ($subscriptions) {
                foreach ($subscriptions as $subscription) {
                    $alreadyRenewed = ProviderSubscription::query()
                        ->where('provider_id', $subscription->provider_id)
                        ->where('status', ProviderSubscription::STATUS_ACTIVE)
                        ->where('starts_at', '>=', $subscription->ends_at)
                        ->exists();

                    if ($alreadyRenewed) {
                        continue;
                    }

                    $daysRemaining = max(1, now()->diffInDays($subscription->ends_at, false));
                    $subscription->provider?->notify(
                        new ProviderSubscriptionEndingSoonNotification($subscription, $daysRemaining)
                    );
                    $subscription->update(['reminder_sent_at' => now()]);
                }
            }, 'id');

        $this->remindTrialsEndingSoon($start, $end);

        $this->info('Provider subscription reminders processed successfully.');

        return self::SUCCESS;
    }

    /**
     * Emails businesses whose free trial is about to end and who have not picked a plan yet.
     */
    protected function remindTrialsEndingSoon(\DateTimeInterface $start, \DateTimeInterface $end): void
    {
        $cheapestPlanPrice = (float) SubscriptionPlan::query()->where('is_active', true)->min('price');

        BusinessProfile::query()
            ->with('user')
            ->whereNull('trial_reminder_sent_at')
            ->where('trial_ends_at', '>', now())
            ->whereBetween('trial_ends_at', [$start, $end])
            ->whereDoesntHave('user.providerSubscriptions', fn ($subscription) => $subscription
                ->where('status', ProviderSubscription::STATUS_ACTIVE)
                ->where('ends_at', '>', now()))
            ->chunkById(100, function ($profiles) use ($cheapestPlanPrice) {
                foreach ($profiles as $profile) {
                    $daysRemaining = (int) max(1, ceil(now()->diffInHours($profile->trial_ends_at) / 24));
                    $profile->user?->notify(new ProviderTrialEndingSoonNotification($daysRemaining, $cheapestPlanPrice));
                    $profile->update(['trial_reminder_sent_at' => now()]);
                }
            }, 'id');
    }
}
