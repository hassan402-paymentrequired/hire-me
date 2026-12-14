<?php

use App\Models\BusinessProfile;
use App\Models\ProviderSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\ProviderTrialEndingSoonNotification;
use App\Support\Subscriptions\SubscriptionFeature;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-13 09:00:00'));
    Notification::fake();
    config([
        'subscriptions.enabled' => true,
        'subscriptions.trial_days' => 30,
        'features.online_payments' => false,
        'services.paystack.secret_key' => 'sk_test_subscription',
    ]);
});

function subscribedProvider(array $profile = []): User
{
    $provider = User::factory()->create(['role' => 'provider', 'is_verified' => true]);
    BusinessProfile::factory()->create([
        'user_id' => $provider->id,
        'slug' => 'studio-'.$provider->id,
        'has_onboarded' => true,
        'has_setup_business_policy' => true,
        ...$profile,
    ]);

    return $provider->refresh();
}

function fakeSubscriptionPaystack(string $status = 'success', ?float $amount = null): void
{
    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/sub', 'access_code' => 'sub']]),
        'api.paystack.co/transaction/verify/*' => fn ($request) => Http::response(['status' => true, 'data' => [
            'status' => $status,
            'amount' => ($amount ?? (float) ProviderSubscription::where('payment_reference', basename($request->url()))->first()->plan->price) * 100,
            'reference' => basename($request->url()),
            'gateway_response' => $status === 'success' ? 'Approved' : 'Declined',
        ]]),
    ]);
}

function subscriptionPlan(string $slug): SubscriptionPlan
{
    return SubscriptionPlan::where('slug', $slug)->firstOrFail();
}

test('the launch plans are Basic at 2,000 and Pro at 5,000 a month', function () {
    expect((float) subscriptionPlan('basic')->price)->toBe(2000.0)
        ->and(subscriptionPlan('basic')->duration_days)->toBe(30)
        ->and(subscriptionPlan('basic')->max_team_members)->toBe(0)
        ->and((float) subscriptionPlan('pro')->price)->toBe(5000.0)
        ->and(subscriptionPlan('pro')->max_team_members)->toBeNull();
});

test('a new business starts with a 30 day free trial', function () {
    $provider = subscribedProvider();

    expect($provider->businessProfile->trial_ends_at->equalTo(now()->addDays(30)))->toBeTrue()
        ->and(SubscriptionFeature::canAcceptBookings($provider))->toBeTrue()
        ->and(SubscriptionFeature::summaryForProvider($provider)['state'])->toBe('trial');
});

test('choosing a plan sends the provider to Paystack and does not switch it on yet', function () {
    fakeSubscriptionPaystack();
    $provider = subscribedProvider(['trial_ends_at' => now()->subDay()]);

    $this->actingAs($provider)
        ->post(route('business.billing.subscribe'), ['plan_id' => subscriptionPlan('basic')->id])
        ->assertRedirect('https://checkout.paystack.com/sub');

    $subscription = $provider->providerSubscriptions()->sole();
    expect($subscription->status)->toBe(ProviderSubscription::STATUS_PENDING)
        ->and(SubscriptionFeature::canAcceptBookings($provider))->toBeFalse();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'transaction/initialize')
        && $request['amount'] === 200000
        && $request['metadata']['type'] === 'provider_subscription');
});

test('choosing a plan works while online payments are switched off', function () {
    fakeSubscriptionPaystack();
    config(['features.online_payments' => false]);
    $provider = subscribedProvider();

    $this->actingAs($provider)
        ->post(route('business.billing.subscribe'), ['plan_id' => subscriptionPlan('pro')->id])
        ->assertRedirect('https://checkout.paystack.com/sub');
});

test('a confirmed payment switches the plan on for 30 days', function () {
    fakeSubscriptionPaystack();
    $provider = subscribedProvider(['trial_ends_at' => now()->subDay()]);

    $this->actingAs($provider)->post(route('business.billing.subscribe'), ['plan_id' => subscriptionPlan('basic')->id]);
    $reference = $provider->providerSubscriptions()->sole()->payment_reference;

    $this->actingAs($provider)
        ->get(route('business.billing.callback', ['reference' => $reference]))
        ->assertRedirect(route('business.billing'))
        ->assertSessionHas('success-toast');

    $subscription = $provider->providerSubscriptions()->sole();
    expect($subscription->status)->toBe(ProviderSubscription::STATUS_ACTIVE)
        ->and((float) $subscription->amount_paid)->toBe(2000.0)
        ->and($subscription->ends_at->equalTo(now()->addDays(30)))->toBeTrue()
        ->and(SubscriptionFeature::canAcceptBookings($provider))->toBeTrue();
});

test('a failed payment leaves the plan off', function () {
    fakeSubscriptionPaystack('failed');
    $provider = subscribedProvider(['trial_ends_at' => now()->subDay()]);

    $this->actingAs($provider)->post(route('business.billing.subscribe'), ['plan_id' => subscriptionPlan('basic')->id]);
    $reference = $provider->providerSubscriptions()->sole()->payment_reference;

    $this->actingAs($provider)
        ->get(route('business.billing.callback', ['reference' => $reference]))
        ->assertSessionHas('error-toast');

    expect($provider->providerSubscriptions()->sole()->status)->toBe(ProviderSubscription::STATUS_PENDING)
        ->and(SubscriptionFeature::canAcceptBookings($provider))->toBeFalse();
});

test('paying less than the plan price does not switch it on', function () {
    fakeSubscriptionPaystack('success', 500);
    $provider = subscribedProvider(['trial_ends_at' => now()->subDay()]);

    $this->actingAs($provider)->post(route('business.billing.subscribe'), ['plan_id' => subscriptionPlan('basic')->id]);
    $reference = $provider->providerSubscriptions()->sole()->payment_reference;
    $this->actingAs($provider)->get(route('business.billing.callback', ['reference' => $reference]));

    expect($provider->providerSubscriptions()->sole()->status)->toBe(ProviderSubscription::STATUS_PENDING);
});

test('the Paystack webhook switches the plan on once even if it arrives twice', function () {
    fakeSubscriptionPaystack();
    $provider = subscribedProvider(['trial_ends_at' => now()->subDay()]);
    $this->actingAs($provider)->post(route('business.billing.subscribe'), ['plan_id' => subscriptionPlan('pro')->id]);
    $reference = $provider->providerSubscriptions()->sole()->payment_reference;

    $payload = json_encode(['event' => 'charge.success', 'data' => [
        'reference' => $reference,
        'amount' => 500000,
        'metadata' => ['type' => 'provider_subscription', 'provider_id' => $provider->id],
    ]]);
    $signature = hash_hmac('sha512', $payload, 'sk_test_subscription');

    foreach (range(1, 2) as $attempt) {
        $this->call('POST', route('paystack.webhook'), [], [], [], [
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();
    }

    $subscription = $provider->providerSubscriptions()->sole();
    expect($subscription->status)->toBe(ProviderSubscription::STATUS_ACTIVE)
        ->and($subscription->ends_at->equalTo(now()->addDays(30)))->toBeTrue();
});

test('paying for the same plan again adds a month after the current one', function () {
    fakeSubscriptionPaystack();
    $provider = subscribedProvider(['trial_ends_at' => now()->subDay()]);

    foreach (range(1, 2) as $month) {
        $this->actingAs($provider)->post(route('business.billing.subscribe'), ['plan_id' => subscriptionPlan('basic')->id]);
        $reference = $provider->providerSubscriptions()->where('status', 'pending')->sole()->payment_reference;
        $this->actingAs($provider)->get(route('business.billing.callback', ['reference' => $reference]));
    }

    expect(SubscriptionFeature::summaryForProvider($provider)['ends_at'])
        ->toBe(now()->addDays(60)->toIso8601String());
});

test('switching to another plan starts it straight away', function () {
    fakeSubscriptionPaystack();
    $provider = subscribedProvider(['trial_ends_at' => now()->subDay()]);

    foreach (['basic', 'pro'] as $slug) {
        $this->actingAs($provider)->post(route('business.billing.subscribe'), ['plan_id' => subscriptionPlan($slug)->id]);
        $reference = $provider->providerSubscriptions()->where('status', 'pending')->sole()->payment_reference;
        $this->actingAs($provider)->get(route('business.billing.callback', ['reference' => $reference]));
    }

    expect(SubscriptionFeature::activeSubscriptionForProvider($provider)->plan->slug)->toBe('pro')
        ->and($provider->providerSubscriptions()->where('status', 'cancelled')->count())->toBe(1);
});

test('a business whose trial ended without a plan is hidden and cannot be booked', function () {
    $paused = subscribedProvider(['trial_ends_at' => now()->subDay()]);
    $onTrial = subscribedProvider();
    $client = User::factory()->create(['role' => 'client']);

    $bookableIds = SubscriptionFeature::scopeToBookableProviders(User::query())->pluck('id');
    expect($bookableIds)->toContain($onTrial->id)->not->toContain($paused->id);

    $this->actingAs($client)
        ->get(route('marketplace.booking', $paused->businessProfile->slug))
        ->assertRedirect()
        ->assertSessionHas('error-toast', 'This business is not taking new bookings right now.');
});

test('nothing is locked while subscriptions are switched off', function () {
    config(['subscriptions.enabled' => false]);
    $provider = subscribedProvider(['trial_ends_at' => now()->subYear()]);

    expect(SubscriptionFeature::canAcceptBookings($provider))->toBeTrue()
        ->and(SubscriptionFeature::scopeToBookableProviders(User::query())->pluck('id'))->toContain($provider->id);
});

test('the Basic plan cannot add team members but Pro can', function () {
    $provider = subscribedProvider(['trial_ends_at' => now()->subDay()]);
    $subscription = $provider->providerSubscriptions()->create([
        'subscription_plan_id' => subscriptionPlan('basic')->id,
        'status' => ProviderSubscription::STATUS_ACTIVE,
        'starts_at' => now(),
        'ends_at' => now()->addDays(30),
    ]);
    $invite = ['name' => 'Amara Obi', 'email' => 'amara@example.com', 'role' => 'staff'];

    $this->actingAs($provider)
        ->post(route('business.team.store'), $invite)
        ->assertSessionHas('error-toast');
    expect($provider->teamMembers()->count())->toBe(0);

    $subscription->update(['subscription_plan_id' => subscriptionPlan('pro')->id]);

    $this->actingAs($provider)
        ->post(route('business.team.store'), $invite)
        ->assertSessionHas('success-toast');
    expect($provider->teamMembers()->count())->toBe(1);
});

test('the billing page shows the trial and both plans', function () {
    $provider = subscribedProvider();

    $this->actingAs($provider)
        ->get(route('business.billing'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('provider/billing/index')
            ->where('status.state', 'trial')
            ->where('status.days_left', 30)
            ->has('plans', 2)
            ->where('plans.0.name', 'Basic'));
});

test('a business gets one email when its free trial is about to end', function () {
    $endingSoon = subscribedProvider(['trial_ends_at' => now()->addDays(2)]);
    $plentyLeft = subscribedProvider(['trial_ends_at' => now()->addDays(20)]);
    $alreadyPaid = subscribedProvider(['trial_ends_at' => now()->addDays(2)]);
    $alreadyPaid->providerSubscriptions()->create([
        'subscription_plan_id' => subscriptionPlan('basic')->id,
        'status' => ProviderSubscription::STATUS_ACTIVE,
        'starts_at' => now(),
        'ends_at' => now()->addDays(30),
    ]);

    $this->artisan('app:send-provider-subscription-reminders')->assertSuccessful();
    $this->artisan('app:send-provider-subscription-reminders')->assertSuccessful();

    Notification::assertSentToTimes($endingSoon, ProviderTrialEndingSoonNotification::class, 1);
    Notification::assertSentTo($endingSoon, fn (ProviderTrialEndingSoonNotification $notification) => $notification->daysRemaining === 2
        && $notification->cheapestPlanPrice === 2000.0
        && str_contains($notification->toMail($endingSoon)->subject, '2 days'));
    Notification::assertNotSentTo($plentyLeft, ProviderTrialEndingSoonNotification::class);
    Notification::assertNotSentTo($alreadyPaid, ProviderTrialEndingSoonNotification::class);
});

test('the home page shows pricing only while subscriptions are switched on', function () {
    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('guest/welcome')
            ->has('plans', 2)
            ->where('plans.0.price', 2000)
            ->where('trialDays', 30));

    config(['subscriptions.enabled' => false]);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->has('plans', 0));
});
