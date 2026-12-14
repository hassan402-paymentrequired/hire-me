<?php

namespace App\Http\Controllers\Provider\Billing;

use App\Http\Controllers\Controller;
use App\Models\ProviderSubscription;
use App\Models\SubscriptionPlan;
use App\Services\ProviderSubscriptionCheckoutService;
use App\Support\Subscriptions\SubscriptionFeature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class SubscriptionBillingController extends Controller
{
    protected function provider()
    {
        abort_unless(auth_user()->hasProviderSetup(), 403);

        return auth_user()->managedProvider();
    }

    public function index(): Response
    {
        SubscriptionFeature::ensureEnabled();

        $provider = $this->provider();
        $plans = SubscriptionPlan::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('price')
            ->get();
        $currentSubscription = SubscriptionFeature::activeSubscriptionForProvider($provider);

        return Inertia::render('provider/billing/index', [
            'status' => SubscriptionFeature::summaryForProvider($provider),
            'plans' => $plans->map(fn (SubscriptionPlan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'slug' => $plan->slug,
                'price' => (float) $plan->price,
                'duration_days' => $plan->duration_days,
                'description' => $plan->description,
                'features' => $plan->features ?? [],
            ]),
            'currentSubscription' => $currentSubscription ? [
                'id' => $currentSubscription->id,
                'status' => $currentSubscription->status,
                'starts_at' => $currentSubscription->starts_at?->toIso8601String(),
                'ends_at' => $currentSubscription->ends_at?->toIso8601String(),
                'plan' => [
                    'id' => $currentSubscription->plan?->id,
                    'name' => $currentSubscription->plan?->name,
                    'price' => (float) ($currentSubscription->plan?->price ?? 0),
                    'duration_days' => $currentSubscription->plan?->duration_days,
                ],
            ] : null,
            'history' => $provider->providerSubscriptions()
                ->with('plan')
                ->where('status', '!=', ProviderSubscription::STATUS_PENDING)
                ->latest('ends_at')
                ->limit(10)
                ->get()
                ->map(fn (ProviderSubscription $subscription) => [
                    'id' => $subscription->id,
                    'status' => $subscription->starts_at?->isFuture() ? 'upcoming' : $subscription->status,
                    'starts_at' => $subscription->starts_at?->toIso8601String(),
                    'ends_at' => $subscription->ends_at?->toIso8601String(),
                    'plan_name' => $subscription->plan?->name,
                    'price' => (float) ($subscription->amount_paid ?? $subscription->plan?->price ?? 0),
                ]),
        ]);
    }

    /**
     * Sends the provider to Paystack to pay for a plan. The plan only starts once Paystack confirms payment.
     */
    public function subscribe(Request $request, ProviderSubscriptionCheckoutService $checkout): SymfonyResponse
    {
        SubscriptionFeature::ensureEnabled();

        $provider = $this->provider();
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:subscription_plans,id'],
        ]);

        $plan = SubscriptionPlan::query()->where('is_active', true)->findOrFail($validated['plan_id']);
        $paymentUrl = $checkout->start($provider, $plan, auth_user()->email);

        if (! $paymentUrl) {
            return back()->with('error-toast', 'We could not reach the payment page. Please try again.');
        }

        return Inertia::location($paymentUrl);
    }

    /**
     * Paystack sends the provider back here after paying.
     */
    public function callback(Request $request, ProviderSubscriptionCheckoutService $checkout): RedirectResponse
    {
        SubscriptionFeature::ensureEnabled();

        $provider = $this->provider();
        $reference = (string) $request->query('reference', $request->query('trxref', ''));
        $subscription = $reference !== ''
            ? $provider->providerSubscriptions()->where('payment_reference', $reference)->first()
            : null;

        if (! $subscription) {
            return to_route('business.billing')->with('error-toast', 'We could not find that payment.');
        }

        $subscription = $checkout->confirm($reference);

        if ($subscription?->status === ProviderSubscription::STATUS_ACTIVE) {
            return to_route('business.billing')->with('success-toast', 'Payment received. Your plan is active.');
        }

        return to_route('business.billing')->with('error-toast', 'Your payment was not completed. You have not been charged for a plan.');
    }
}
