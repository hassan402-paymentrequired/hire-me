<?php

use App\Models\Appointment;
use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\ProviderServiceCategory;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function providerWithServiceCategory(): array
{
    $provider = User::factory()->create(['role' => 'provider']);
    $category = Category::create(['name' => 'Beauty', 'slug' => 'beauty']);
    BusinessProfile::factory()->create([
        'user_id' => $provider->id,
        'category' => 'beauty',
        'has_onboarded' => true,
    ]);
    $serviceCategory = ProviderServiceCategory::create([
        'provider_id' => $provider->id,
        'name' => 'Braids',
        'slug' => 'braids',
    ]);

    return [$provider, $serviceCategory, $category];
}

test('a service can be created hidden from booking', function () {
    [$provider, $serviceCategory] = providerWithServiceCategory();

    $this->actingAs($provider)
        ->post('/business/services', [
            'service_category_id' => $serviceCategory->id,
            'name' => 'Braids (medium)',
            'price' => 15000,
            'duration_minutes' => 180,
            'status' => 'inactive',
        ])
        ->assertSessionHasNoErrors();

    expect(Service::where('provider_id', $provider->id)->first()->status)->toBe('inactive');
});

test('updating a service can change its availability', function () {
    [$provider, $serviceCategory, $category] = providerWithServiceCategory();
    $service = Service::factory()->create([
        'provider_id' => $provider->id,
        'category_id' => $category->id,
        'service_category_id' => $serviceCategory->id,
    ]);

    $this->actingAs($provider)
        ->put("/business/services/{$service->id}", [
            'service_category_id' => $serviceCategory->id,
            'name' => $service->name,
            'price' => 9000,
            'duration_minutes' => 60,
            'status' => 'inactive',
        ])
        ->assertSessionHasNoErrors();

    expect($service->fresh()->status)->toBe('inactive');
});

test('services page shares bookings this month per service', function () {
    [$provider, $serviceCategory, $category] = providerWithServiceCategory();
    Service::factory()->create([
        'provider_id' => $provider->id,
        'category_id' => $category->id,
        'service_category_id' => $serviceCategory->id,
    ]);

    $this->actingAs($provider)
        ->get('/business/services')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('provider/business/services/index')
            ->where('services.data.0.bookings_this_month', 0)
            ->where('stats.mostBooked', null));
});

test('a service can be saved with a starting price', function () {
    [$provider, $serviceCategory] = providerWithServiceCategory();

    $this->actingAs($provider)
        ->post('/business/services', [
            'service_category_id' => $serviceCategory->id,
            'name' => 'Knotless braids',
            'price' => 45000,
            'price_is_starting' => true,
            'duration_minutes' => 300,
        ])
        ->assertSessionHasNoErrors();

    $service = Service::where('provider_id', $provider->id)->first();
    expect($service->price_is_starting)->toBeTrue();

    $this->actingAs($provider)
        ->put("/business/services/{$service->id}", [
            'service_category_id' => $serviceCategory->id,
            'name' => 'Knotless braids',
            'price' => 45000,
            'price_is_starting' => false,
            'duration_minutes' => 300,
        ])
        ->assertSessionHasNoErrors();

    expect($service->fresh()->price_is_starting)->toBeFalse();
});

test('deleting a service keeps its past bookings', function () {
    [$provider, $serviceCategory, $category] = providerWithServiceCategory();
    $service = Service::factory()->create([
        'provider_id' => $provider->id,
        'category_id' => $category->id,
        'service_category_id' => $serviceCategory->id,
        'status' => 'active',
    ]);
    $appointment = Appointment::factory()->create([
        'provider_id' => $provider->id,
        'service_id' => $service->id,
        'status' => 'completed',
    ]);

    $this->actingAs($provider)
        ->delete("/business/services/{$service->id}")
        ->assertSessionHasNoErrors();

    expect(Service::find($service->id))->toBeNull()
        ->and(Service::withTrashed()->find($service->id)->status)->toBe('inactive')
        ->and($appointment->fresh())->not->toBeNull()
        ->and($appointment->fresh()->service->name)->toBe($service->name);

    $this->actingAs($provider)
        ->get('/business/services')
        ->assertInertia(fn (Assert $page) => $page
            ->has('services.data', 0)
            ->where('stats.totalServices', 0));
});

test('the services list filters by category on the server', function () {
    [$provider, $serviceCategory, $category] = providerWithServiceCategory();
    $otherCategory = ProviderServiceCategory::create([
        'provider_id' => $provider->id,
        'name' => 'Nails',
        'slug' => 'nails',
    ]);

    Service::factory()->count(13)->create([
        'provider_id' => $provider->id,
        'category_id' => $category->id,
        'service_category_id' => $serviceCategory->id,
    ]);
    $nailService = Service::factory()->create([
        'provider_id' => $provider->id,
        'category_id' => $category->id,
        'service_category_id' => $otherCategory->id,
    ]);

    $this->actingAs($provider)
        ->get('/business/services?category='.$otherCategory->id)
        ->assertInertia(fn (Assert $page) => $page
            ->has('services.data', 1)
            ->where('services.data.0.id', $nailService->id)
            ->where('filters.category', $otherCategory->id)
            ->where('stats.totalServices', 14));
});

test('bookings this month count services booked alongside others', function () {
    [$provider, $serviceCategory, $category] = providerWithServiceCategory();
    [$main, $addOn] = Service::factory()->count(2)->create([
        'provider_id' => $provider->id,
        'category_id' => $category->id,
        'service_category_id' => $serviceCategory->id,
    ]);
    $appointment = Appointment::factory()->create([
        'provider_id' => $provider->id,
        'service_id' => $main->id,
        'status' => 'confirmed',
        'start_time' => now()->startOfMonth()->addDay(),
        'end_time' => now()->startOfMonth()->addDay()->addHour(),
    ]);
    $appointment->services()->attach([$main->id, $addOn->id]);

    $this->actingAs($provider)
        ->get('/business/services')
        ->assertInertia(fn (Assert $page) => $page
            ->where('services.data', fn ($services) => collect($services)->every(fn ($service) => $service['bookings_this_month'] === 1)));
});

test('a service duration must be realistic', function () {
    [$provider, $serviceCategory] = providerWithServiceCategory();

    $this->actingAs($provider)
        ->post('/business/services', [
            'service_category_id' => $serviceCategory->id,
            'name' => 'Too long',
            'price' => 15000,
            'duration_minutes' => 5000,
        ])
        ->assertSessionHasErrors('duration_minutes');
});
