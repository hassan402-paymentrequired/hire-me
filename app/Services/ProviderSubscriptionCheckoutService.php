<?php

namespace App\Services;

use App\Models\ProviderSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Cache\CacheService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Providers pay for their monthly plan through Paystack. This runs whether or not
 * clients pay online, because the plan is what Proxideck charges providers.
 */
class ProviderSubscriptionCheckoutService
{
    public const METADATA_TYPE = 'provider_subscription';

    public function __construct(private PaystackService $paystack) {}

    /**
     * Records a pending plan and returns the Paystack page to pay on, or null if Paystack is unavailable.
     */
    public function start(User $provider, SubscriptionPlan $plan, string $payerEmail): ?string
    {
        $subscription = $provider->providerSubscriptions()->create([
            'subscription_plan_id' => $plan->id,
            'status' => ProviderSubscription::STATUS_PENDING,
            'payment_reference' => 'SUB_'.Str::ulid(),
            'starts_at' => now(),
            'ends_at' => now(),
            'metadata' => ['source' => 'provider_billing_page'],
        ]);

        $response = $this->paystack->initializeTransaction([
            'email' => $payerEmail,
            'amount' => (float) $plan->price,
            'reference' => $subscription->payment_reference,
            'callback_url' => route('business.billing.callback'),
            'metadata' => [
                'type' => self::METADATA_TYPE,
                'provider_id' => $provider->id,
                'plan' => $plan->slug,
            ],
        ]);

        if (! $response['success']) {
            $subscription->delete();

            return null;
        }

        return $response['data']['authorization_url'];
    }

    /**
     * Checks the payment with Paystack and switches the plan on. Safe to call from both the callback and the webhook.
     */
    public function confirm(string $reference): ?ProviderSubscription
    {
        $subscription = ProviderSubscription::query()->where('payment_reference', $reference)->first();

        if (! $subscription) {
            return null;
        }

        if ($subscription->status !== ProviderSubscription::STATUS_PENDING) {
            return $subscription;
        }

        $verification = $this->paystack->verifyTransaction($reference);

        if (! ($verification['success'] ?? false) || ($verification['status'] ?? null) !== 'success') {
            return $subscription;
        }

        return $this->activate($subscription, (float) $verification['amount']);
    }

    /**
     * Paying for the same plan again adds a month after the current one; paying for a different plan starts it now.
     */
    public function activate(ProviderSubscription $pending, float $amountPaid): ProviderSubscription
    {
        return DB::transaction(function () use ($pending, $amountPaid): ProviderSubscription {
            $subscription = ProviderSubscription::query()->with('plan')->lockForUpdate()->findOrFail($pending->id);

            if ($subscription->status !== ProviderSubscription::STATUS_PENDING) {
                return $subscription;
            }

            if ($amountPaid + 0.001 < (float) $subscription->plan->price) {
                Log::warning('Subscription payment was less than the plan price', [
                    'reference' => $subscription->payment_reference,
                    'amount_paid' => $amountPaid,
                    'price' => $subscription->plan->price,
                ]);

                return $subscription;
            }

            $current = ProviderSubscription::query()
                ->where('provider_id', $subscription->provider_id)
                ->active()
                ->lockForUpdate()
                ->latest('ends_at')
                ->first();

            $startsAt = now();

            if ($current && $current->subscription_plan_id === $subscription->subscription_plan_id) {
                $startsAt = $current->ends_at;
            } elseif ($current) {
                $current->update([
                    'status' => ProviderSubscription::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'ends_at' => now(),
                ]);
            }

            $subscription->update([
                'status' => ProviderSubscription::STATUS_ACTIVE,
                'amount_paid' => $amountPaid,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->copy()->addDays($subscription->plan->duration_days),
            ]);

            CacheService::clearMarketplaceCache();

            return $subscription;
        });
    }
}
