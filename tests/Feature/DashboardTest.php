<?php

use App\Models\Appointment;
use App\Models\BusinessProfile;
use App\Models\Review;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('business.dashboard'))->assertRedirect(route('login'));
});

test('onboarded providers can visit the business dashboard', function () {
    $provider = User::factory()->create(['role' => 'provider']);
    BusinessProfile::factory()->create([
        'user_id' => $provider->id,
        'address' => '1 Main St',
        'has_onboarded' => true,
    ]);

    $this->actingAs($provider)
        ->get(route('business.dashboard'))
        ->assertOk();
});

test('the business dashboard shares weekly revenue, today summary and booking link', function () {
    $provider = User::factory()->create(['role' => 'provider']);
    $profile = BusinessProfile::factory()->create([
        'user_id' => $provider->id,
        'address' => '1 Main St',
        'has_onboarded' => true,
    ]);

    $this->actingAs($provider)
        ->get(route('business.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('provider/dashboard/index')
            ->has('revenueThisWeek', 7)
            ->has('revenueThisWeek.0', fn (Assert $day) => $day
                ->hasAll(['label', 'date', 'earned', 'booked', 'is_today'])
            )
            ->where('today.count', 0)
            ->where('booking_url', route('provider.show', $profile->slug))
        );
});

function dashboardProvider(): User
{
    $provider = User::factory()->create(['role' => 'provider']);
    BusinessProfile::factory()->create([
        'user_id' => $provider->id,
        'address' => '1 Main St',
        'has_onboarded' => true,
    ]);

    return $provider;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function dashboardAppointment(User $provider, array $attributes): Appointment
{
    $start = $attributes['start_time'] ?? now();

    return Appointment::factory()->create([
        'provider_id' => $provider->id,
        'end_time' => $start->copy()->addHour(),
        'price' => 10000,
        ...$attributes,
    ]);
}

test('revenue only counts visits that happened this month so far', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
    $provider = dashboardProvider();

    dashboardAppointment($provider, ['status' => 'completed', 'start_time' => now()->subDays(2)]);
    dashboardAppointment($provider, ['status' => 'pending_completion', 'start_time' => now()->subDay()]);
    dashboardAppointment($provider, ['status' => 'confirmed', 'start_time' => now()->addDays(3)]);
    dashboardAppointment($provider, ['status' => 'completed', 'start_time' => now()->addMonth()]);

    $this->actingAs($provider)
        ->get(route('business.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenue.value', 20000)
            ->where('stats.revenue.change', null)
        );
});

test('revenue is compared with the same stretch of last month', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
    $provider = dashboardProvider();

    dashboardAppointment($provider, ['status' => 'completed', 'start_time' => now()->subDay(), 'price' => 15000]);
    dashboardAppointment($provider, ['status' => 'completed', 'start_time' => now()->subMonth()->subDay(), 'price' => 10000]);
    dashboardAppointment($provider, ['status' => 'completed', 'start_time' => now()->subMonth()->addDays(5), 'price' => 90000]);

    $this->actingAs($provider)
        ->get(route('business.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenue.value', 15000)
            ->where('stats.revenue.change', 50)
        );
});

test('new clients only counts people booking for the first time', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
    $provider = dashboardProvider();
    $returningClient = User::factory()->create();
    $newClient = User::factory()->create();

    dashboardAppointment($provider, ['status' => 'completed', 'client_id' => $returningClient->id, 'created_at' => now()->subMonths(2), 'start_time' => now()->subMonths(2)]);
    dashboardAppointment($provider, ['status' => 'confirmed', 'client_id' => $returningClient->id, 'created_at' => now()->subDay()]);
    dashboardAppointment($provider, ['status' => 'confirmed', 'client_id' => $newClient->id, 'created_at' => now()->subDay()]);
    dashboardAppointment($provider, ['status' => 'pending', 'client_id' => null, 'client_email' => 'guest@example.com', 'created_at' => now()->subDay()]);

    $this->actingAs($provider)
        ->get(route('business.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.new_clients.value', 2)
            ->where('stats.bookings.value', 3)
        );
});

test('rating change is how far this month moved the all-time rating', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
    $provider = dashboardProvider();
    $client = User::factory()->create();

    $review = fn (int $rating, $createdAt) => Review::forceCreate([
        'appointment_id' => dashboardAppointment($provider, ['status' => 'completed', 'client_id' => $client->id])->id,
        'user_id' => $client->id,
        'provider_id' => $provider->id,
        'rating' => $rating,
        'created_at' => $createdAt,
    ]);

    $review(4, now()->subMonth());
    $review(5, now()->subDay());

    $this->actingAs($provider)
        ->get(route('business.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.rating.value', 4.5)
            ->where('stats.rating.change', 0.5)
        );
});

test('rating has no change to show before there are older reviews', function () {
    $provider = dashboardProvider();

    $this->actingAs($provider)
        ->get(route('business.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.rating.value', 0)
            ->where('stats.rating.change', null)
        );
});

test('upcoming appointments include pending bookings and link to each one', function () {
    $provider = dashboardProvider();
    $pending = dashboardAppointment($provider, ['status' => 'pending', 'start_time' => now()->addHours(5)]);
    dashboardAppointment($provider, ['status' => 'confirmed', 'start_time' => now()->addDays(2)]);
    dashboardAppointment($provider, ['status' => 'cancelled', 'start_time' => now()->addHour()]);

    $this->actingAs($provider)
        ->get(route('business.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('upcomingAppointments', 2)
            ->where('upcomingAppointments.0.id', $pending->id)
            ->where('upcomingAppointments.0.status', 'pending')
            ->where('upcomingAppointments.0.href', route('schedule.appointments.index', ['appointment' => $pending->id], false))
            ->missing('upcomingAppointments.0.avatar')
        );
});

test('weekly revenue splits earned money from booked visits', function () {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(12, 0));
    $provider = dashboardProvider();

    dashboardAppointment($provider, ['status' => 'completed', 'start_time' => now()->subDay(), 'price' => 8000]);
    dashboardAppointment($provider, ['status' => 'confirmed', 'start_time' => now()->addDay(), 'price' => 5000]);

    $this->actingAs($provider)
        ->get(route('business.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('revenueThisWeek.1.earned', 8000)
            ->where('revenueThisWeek.3.booked', 5000)
            ->where('revenueThisWeek.2.is_today', true)
        );
});

test('payout issues only show while online payments are on', function (bool $onlinePayments) {
    config(['features.online_payments' => $onlinePayments]);
    $provider = dashboardProvider();
    $wallet = Wallet::firstOrCreate(['user_id' => $provider->id], ['balance' => 0]);

    WalletTransaction::create([
        'wallet_id' => $wallet->id,
        'user_id' => $provider->id,
        'type' => WalletTransaction::TYPE_WITHDRAWAL,
        'status' => WalletTransaction::STATUS_FAILED,
        'amount' => 1000,
        'balance_before' => 1000,
        'balance_after' => 0,
    ]);

    $this->actingAs($provider)
        ->get(route('business.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('needsAttention', fn ($items) => collect($items)->contains('type', 'payout_issues') === $onlinePayments)
        );
})->with([
    'online payments on' => [true],
    'online payments off' => [false],
]);
