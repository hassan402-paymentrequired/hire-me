<?php

namespace App\Support\Subscriptions;

use App\Models\ProviderSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class SubscriptionFeature
{
    public const STATE_DISABLED = 'disabled';

    public const STATE_TRIAL = 'trial';

    public const STATE_ACTIVE = 'active';

    public const STATE_EXPIRED = 'expired';

    public static function enabled(): bool
    {
        return (bool) config('subscriptions.enabled', false);
    }

    public static function ensureEnabled(): void
    {
        abort_unless(self::enabled(), 404);
    }

    public static function activeSubscriptionForProvider(User $provider): ?ProviderSubscription
    {
        if (! self::enabled()) {
            return null;
        }

        return $provider->providerSubscriptions()
            ->with('plan')
            ->active()
            ->latest('ends_at')
            ->first();
    }

    public static function providerHasActiveSubscription(User $provider): bool
    {
        return self::activeSubscriptionForProvider($provider) !== null;
    }

    public static function trialEndsAt(User $provider): ?CarbonInterface
    {
        return $provider->businessProfile?->trial_ends_at;
    }

    public static function isOnTrial(User $provider): bool
    {
        return (bool) self::trialEndsAt($provider)?->isFuture();
    }

    /**
     * Whether clients can find and book this provider. Always true while subscriptions are switched off.
     */
    public static function canAcceptBookings(User $provider): bool
    {
        if (! self::enabled()) {
            return true;
        }

        return self::isOnTrial($provider) || self::providerHasActiveSubscription($provider);
    }

    /**
     * Limit a provider query to real businesses that are on a trial or a paid plan.
     * Demo shops only open from their own link, so they never show up here.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public static function scopeToBookableProviders(Builder $query): Builder
    {
        $query->whereDoesntHave('businessProfile', fn (Builder $profile) => $profile->where('is_demo', true));

        if (! self::enabled()) {
            return $query;
        }

        return $query->where(function (Builder $access) {
            $access->whereHas('businessProfile', fn (Builder $profile) => $profile->where('trial_ends_at', '>', now()))
                ->orWhereHas('providerSubscriptions', fn (Builder $subscription) => $subscription->active());
        });
    }

    /**
     * Whether the provider may add another team member. The trial includes everything.
     */
    public static function canAddTeamMember(User $provider): bool
    {
        if (! self::enabled() || self::isOnTrial($provider)) {
            return true;
        }

        $plan = self::activeSubscriptionForProvider($provider)?->plan;

        return (bool) $plan?->allowsTeamMembers($provider->teamMembers()->count());
    }

    /**
     * A short summary for the provider's own screens.
     *
     * @return array{state: string, trial_ends_at: string|null, ends_at: string|null, plan_name: string|null, days_left: int|null}
     */
    public static function summaryForProvider(User $provider): array
    {
        if (! self::enabled()) {
            return ['state' => self::STATE_DISABLED, 'trial_ends_at' => null, 'ends_at' => null, 'plan_name' => null, 'days_left' => null];
        }

        $subscription = self::activeSubscriptionForProvider($provider);
        $trialEndsAt = self::trialEndsAt($provider);
        $paidUntil = $subscription
            ? $provider->providerSubscriptions()
                ->where('status', ProviderSubscription::STATUS_ACTIVE)
                ->max('ends_at')
            : null;
        $endsAt = $paidUntil
            ? Carbon::parse($paidUntil)
            : ($trialEndsAt?->isFuture() ? $trialEndsAt : null);

        return [
            'state' => match (true) {
                $subscription !== null => self::STATE_ACTIVE,
                $endsAt !== null => self::STATE_TRIAL,
                default => self::STATE_EXPIRED,
            },
            'trial_ends_at' => $trialEndsAt?->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'plan_name' => $subscription?->plan?->name,
            'days_left' => $endsAt ? (int) max(0, ceil(now()->diffInHours($endsAt) / 24)) : null,
        ];
    }

    /**
     * Active plans as shown on the public pricing section. Empty while subscriptions are switched off.
     *
     * @return array<int, array{id: string, name: string, price: float, duration_days: int, description: string|null, features: array<int, string>}>
     */
    public static function publicPlans(): array
    {
        if (! self::enabled()) {
            return [];
        }

        return SubscriptionPlan::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('price')
            ->get()
            ->map(fn (SubscriptionPlan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'price' => (float) $plan->price,
                'duration_days' => $plan->duration_days,
                'description' => $plan->description,
                'features' => $plan->features ?? [],
            ])
            ->all();
    }
}
