<?php

use App\Models\Admin;
use App\Models\BusinessProfile;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->provider = User::factory()->create(['role' => 'provider', 'is_verified' => true]);
    $this->profile = BusinessProfile::factory()->create([
        'user_id' => $this->provider->id,
        'business_name' => 'Glow House',
        'has_onboarded' => true,
        'city' => 'Lekki',
        'state' => 'Lagos',
    ]);
});

it('gives the owner a printable poster whose QR leads to their booking page', function () {
    $this->actingAs($this->provider)
        ->get(route('business.qr-poster'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('provider/business/qr-poster')
            ->where('poster.business_name', 'Glow House')
            ->where('poster.area', 'Lekki, Lagos')
            ->where('poster.booking_url', route('provider.show', $this->profile->slug))
            ->where('poster.qr_svg', fn (string $svg) => str_starts_with($svg, '<svg') && str_contains($svg, '<path'))
            ->where('back.url', route('business.dashboard'))
        );
});

it('keeps the poster away from clients', function () {
    $this->actingAs(User::factory()->create(['role' => 'client']))
        ->get(route('business.qr-poster'))
        ->assertRedirect();
});

it('lets an admin print a business poster to deliver to the shop', function () {
    auth('admin')->setUser(Admin::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password', 'role' => 'admin', 'is_active' => true]));

    $this->get(route('admin.users.qr-poster', $this->provider->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('provider/business/qr-poster')
            ->where('poster.business_name', 'Glow House')
            ->where('back.url', route('admin.users.show', $this->provider->id))
        );
});

it('has no poster for someone without a business', function () {
    auth('admin')->setUser(Admin::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password', 'role' => 'admin', 'is_active' => true]));

    $this->get(route('admin.users.qr-poster', User::factory()->create()->id))->assertNotFound();
});
