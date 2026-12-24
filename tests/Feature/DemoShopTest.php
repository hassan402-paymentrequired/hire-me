<?php

use App\Models\Appointment;
use App\Models\BusinessProfile;
use App\Models\User;
use App\Services\Ai\KiroAssistant;
use App\Services\DemoShopService;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setTime(12, 0));
    Notification::fake();
    $this->seed(CategorySeeder::class);
    $this->artisan('app:demo-shop', ['--password' => 'show-me-around'])->assertSuccessful();
    $this->owner = User::firstWhere('email', DemoShopService::OWNER_EMAIL);
    $this->client = User::firstWhere('email', DemoShopService::CLIENT_EMAIL);
});

it('gives the shop a lively dashboard without messaging anyone', function () {
    $this->actingAs($this->owner)
        ->get(route('business.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('is_verified', true)
            ->where('today.count', fn ($count) => $count > 0)
            ->where('stats.rating.value', fn ($rating) => $rating >= 4)
            ->has('upcomingAppointments', 5));

    Notification::assertNothingSent();
});

it('never books the same person twice at once', function () {
    $overlaps = Appointment::query()
        ->join('appointments as other', fn ($join) => $join
            ->on('other.provider_id', '=', 'appointments.provider_id')
            ->on('other.id', '>', 'appointments.id')
            ->on('other.start_time', '<', 'appointments.end_time')
            ->on('other.end_time', '>', 'appointments.start_time')
            ->whereRaw('other.team_member_id <=> appointments.team_member_id'))
        ->count();

    expect($overlaps)->toBe(0);
});

it('lets the shop accept the demo client\'s request', function () {
    $request = Appointment::where('client_id', $this->client->id)->where('status', 'pending')->sole();

    $this->actingAs($this->client)->get(route('client.bookings.show', $request->id))->assertOk();
    $this->actingAs($this->owner)->post(route('provider.appointments.confirm', $request->id))->assertRedirect();

    expect($request->refresh()->status)->toBe('confirmed');
});

it('opens from its link but stays out of search, the sitemap and Kiro', function () {
    $url = route('provider.show', DemoShopService::SLUG);

    $this->get($url)->assertOk()->assertSee('Glow House (Demo)')->assertSee('noindex, nofollow');
    $this->actingAs($this->client)->get(route('marketplace.booking', DemoShopService::SLUG))->assertOk();

    $this->get(route('explore.index'))->assertDontSee('Glow House (Demo)');
    $this->get(route('home'))->assertDontSee('Glow House (Demo)');
    $this->get('/sitemap.xml')->assertDontSee($url, false);
    expect(app(KiroAssistant::class)->searchProviders('Glow House braids'))->toBeEmpty();
});

it('resets to a clean state and keeps the password', function () {
    $count = Appointment::count();
    Appointment::where('client_id', $this->client->id)->update(['status' => 'cancelled']);

    $this->artisan('app:demo-shop --refresh')->assertSuccessful();

    expect(Appointment::count())->toBe($count)
        ->and(Appointment::where('client_id', $this->client->id)->where('status', 'pending')->count())->toBe(1)
        ->and(Hash::check('show-me-around', $this->owner->refresh()->password))->toBeTrue();
});

it('does not create a demo shop on refresh', function () {
    BusinessProfile::query()->delete();

    $this->artisan('app:demo-shop --refresh')->assertSuccessful();

    expect(BusinessProfile::count())->toBe(0);
});

it('never emails made-up addresses', function () {
    expect($this->client->routeNotificationFor('mail'))->toBeNull()
        ->and(User::factory()->create(['email' => 'ada@example.com'])->routeNotificationFor('mail'))->toBe('ada@example.com');
});
