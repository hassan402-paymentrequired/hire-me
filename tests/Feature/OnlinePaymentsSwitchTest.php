<?php

use App\Models\Appointment;
use App\Models\BookingPayment;
use App\Models\BusinessProfile;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkHour;
use App\Support\ProviderSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-23 08:00:00'));
    Notification::fake();
    Queue::fake();
    Http::preventStrayRequests();
    config(['features.online_payments' => false]);

    $this->provider = User::factory()->create(['role' => 'provider', 'is_verified' => true]);
    $this->profile = BusinessProfile::factory()->create([
        'user_id' => $this->provider->id,
        'has_onboarded' => true,
        'settings' => ProviderSettings::sanitize(['accept_online_payment' => true, 'accept_offline_booking' => false]),
    ]);
    WorkHour::create(['provider_id' => $this->provider->id, 'day_of_week' => 'Wednesday', 'start_time' => '09:00', 'end_time' => '18:00', 'is_closed' => false]);
    $this->service = Service::factory()->create(['provider_id' => $this->provider->id, 'duration_minutes' => 60, 'price' => 25000, 'buffer_time_minutes' => 0]);
    $this->client = User::factory()->create(['role' => 'client']);
    $this->book = fn (array $data = []) => $this->actingAs($this->client)->post(route('appointments.store'), [
        'provider_id' => $this->provider->id,
        'service_ids' => [$this->service->id],
        'start_time' => '2026-11-25T11:00:00',
        ...$data,
    ]);
});

it('takes pay-in-person bookings from every provider while online payments are off', function () {
    ($this->book)();

    $appointment = Appointment::sole();
    expect($appointment->payment_method)->toBe('offline')
        ->and($appointment->status)->toBe('pending')
        ->and(BookingPayment::count())->toBe(0);
});

it('refuses an online payment while they are off', function () {
    ($this->book)(['payment_option' => 'online'])->assertSessionHasErrors('payment_option');

    expect(Appointment::count())->toBe(0)->and(BookingPayment::count())->toBe(0);
});

it('only offers pay in person on the booking page', function () {
    $this->actingAs($this->client)
        ->get(route('marketplace.booking', ['slug' => $this->profile->slug, 'service_ids' => $this->service->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.accept_online_payment', false)
            ->where('settings.accept_offline_booking', true)
            ->where('features.online_payments', false));
});

it('keeps the provider’s own choice for when payments come back', function () {
    ($this->book)();
    $this->profile->refresh()->touch();

    expect($this->profile->refresh()->settings['accept_online_payment'])->toBeTrue()
        ->and($this->profile->settings['accept_offline_booking'])->toBeFalse();
});

it('drops the old auto release setting', function () {
    expect(ProviderSettings::resolve(['auto_release_payment' => true]))->not->toHaveKey('auto_release_payment');
});

it('hides the provider earnings and payouts while they are off', function () {
    $this->actingAs($this->provider)->get(route('wallet.withdraw.index'))->assertNotFound();
    $this->actingAs($this->provider)->post(route('wallet.withdraw.create'), ['amount' => 5000])->assertNotFound();
    $this->actingAs($this->provider)->post(route('wallet.withdraw.recipient'), [])->assertNotFound();
});

it('hides the client wallet while online payments are off', function () {
    \App\Models\Wallet::updateOrCreate(['user_id' => $this->client->id], ['balance' => 5000]);

    $this->actingAs($this->client)->get(route('wallet.index'))->assertNotFound();
    $this->actingAs($this->client)->post(route('wallet.client.withdraw'))->assertNotFound();
    $this->actingAs($this->client)->get(route('wallet.payengine.setup'))->assertNotFound();

    $this->actingAs($this->client)
        ->get(route('marketplace.booking', ['slug' => $this->profile->slug, 'service_ids' => $this->service->id]))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.wallet', null));
});
