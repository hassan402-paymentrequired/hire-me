<?php

use App\Models\Appointment;
use App\Models\BusinessProfile;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function analyticsProvider(): User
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
function analyticsAppointment(User $provider, array $attributes): Appointment
{
    $start = $attributes['start_time'] ?? now();

    return Appointment::factory()->create([
        'provider_id' => $provider->id,
        'end_time' => $start->copy()->addHour(),
        'price' => 10000,
        ...$attributes,
    ]);
}

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
});

test('revenue only counts completed visits and has no change without history', function () {
    $provider = analyticsProvider();

    analyticsAppointment($provider, ['status' => 'completed', 'start_time' => now()->subDays(3)]);
    analyticsAppointment($provider, ['status' => 'pending_completion', 'start_time' => now()->subDays(2)]);
    analyticsAppointment($provider, ['status' => 'confirmed', 'start_time' => now()->subDay()]);
    analyticsAppointment($provider, ['status' => 'cancelled', 'start_time' => now()->subDay()]);

    $this->actingAs($provider)
        ->get(route('business.analytics', ['range' => 'this_month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('provider/business/analytics')
            ->where('metrics.revenue', 20000)
            ->where('metrics.revenueChange', null)
            ->where('metrics.bookings', 3)
            ->where('metrics.cancelRate', 25)
            ->where('bookingOutcomes.received', 4)
            ->where('bookingOutcomes.confirmed', 3)
            ->where('bookingOutcomes.completed', 2)
            ->where('bookingOutcomes.cancelled', 1)
        );
});

test('revenue is compared with the same stretch of the previous month', function () {
    $provider = analyticsProvider();

    analyticsAppointment($provider, ['status' => 'completed', 'start_time' => now()->subDay(), 'price' => 15000]);
    analyticsAppointment($provider, ['status' => 'completed', 'start_time' => now()->subMonth()->subDay(), 'price' => 10000]);
    analyticsAppointment($provider, ['status' => 'completed', 'start_time' => now()->subMonth()->addDays(5), 'price' => 90000]);

    $this->actingAs($provider)
        ->get(route('business.analytics', ['range' => 'this_month']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('metrics.revenue', 15000)
            ->where('metrics.revenueChange', 50)
        );
});

test('repeat bookings and areas come from the bookings themselves', function () {
    $provider = analyticsProvider();
    $loyalClient = User::factory()->create();
    $oneTimeClient = User::factory()->create();

    foreach (range(1, 3) as $day) {
        analyticsAppointment($provider, [
            'status' => 'completed',
            'client_id' => $loyalClient->id,
            'start_time' => now()->subDays($day),
            'service_address_city' => 'Ikeja',
        ]);
    }
    analyticsAppointment($provider, [
        'status' => 'confirmed',
        'client_id' => $oneTimeClient->id,
        'start_time' => now()->subDays(4),
        'service_address_city' => null,
        'service_address_state' => null,
    ]);

    $this->actingAs($provider)
        ->get(route('business.analytics', ['range' => 'this_month']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('retentionMetrics.unique_clients', 2)
            ->where('retentionMetrics.returning_clients', 1)
            ->where('retentionMetrics.repeat_bookings', 2)
            ->has('geographicData', 1)
            ->where('geographicData.0.location', 'Ikeja')
            ->where('geographicData.0.bookings', 3)
        );
});

test('an unknown range falls back to this year', function () {
    $this->actingAs(analyticsProvider())
        ->get(route('business.analytics', ['range' => 'forever']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('range', 'this_year')
            ->has('peakHours', 24)
        );
});
