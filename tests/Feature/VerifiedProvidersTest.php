<?php

use App\Models\BusinessProfile;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    foreach (['Verified Studio' => true, 'Unchecked Studio' => false] as $name => $isVerified) {
        $provider = User::factory()->create(['role' => 'provider', 'is_verified' => $isVerified]);
        BusinessProfile::factory()->create(['user_id' => $provider->id, 'business_name' => $name, 'has_onboarded' => true]);
        Service::factory()->create(['provider_id' => $provider->id, 'status' => 'active']);
    }
});

it('only shows verified providers in search', function () {
    $this->get(route('explore.index'))
        ->assertSee('Verified Studio')
        ->assertDontSee('Unchecked Studio');
});

it('only features verified providers on the homepage', function () {
    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->has('featuredProviders', 1))
        ->assertDontSee('Unchecked Studio');
});

it('has no job board or subscription pages while they are parked', function () {
    $this->actingAs(User::where('is_verified', true)->first());

    $this->get('/jobs')->assertNotFound();
    $this->get('/job-board')->assertNotFound();
    config(['subscriptions.enabled' => false]);
    $this->get(route('business.billing'))->assertNotFound();
});
