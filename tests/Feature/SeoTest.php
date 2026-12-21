<?php

use App\Models\BusinessProfile;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->provider = User::factory()->create(['role' => 'provider', 'is_verified' => true]);
    $this->profile = BusinessProfile::factory()->create([
        'user_id' => $this->provider->id,
        'business_name' => 'Glow House',
        'category' => 'salon',
        'city' => 'Lekki',
        'state' => 'Lagos',
        'has_onboarded' => true,
    ]);
    Service::factory()->create(['provider_id' => $this->provider->id, 'name' => 'Silk press', 'price' => 25000, 'status' => 'active']);
});

it('lists public pages and set-up businesses in the sitemap', function () {
    $hidden = BusinessProfile::factory()->create([
        'user_id' => User::factory()->create(['role' => 'provider'])->id,
        'has_onboarded' => false,
    ]);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee(route('home'), false)
        ->assertSee(route('explore.index', ['category' => 'salon']), false)
        ->assertSee(route('provider.show', $this->profile->slug), false)
        ->assertDontSee(route('provider.show', $hidden->slug), false);
});

it('welcomes search and AI crawlers but keeps them out of private pages', function () {
    $this->get('/robots.txt')
        ->assertOk()
        ->assertSee('User-agent: GPTBot')
        ->assertSee('User-agent: ClaudeBot')
        ->assertSee('Disallow: /admin')
        ->assertSee('Disallow: /business')
        ->assertSee('Sitemap: '.route('seo.sitemap'));
});

it('describes Proxideck and its businesses for AI assistants', function () {
    $this->get('/llms.txt')
        ->assertOk()
        ->assertSee('# '.config('app.name'))
        ->assertSee('[Glow House]('.route('provider.show', $this->profile->slug).'): Hair salon, Lekki, Lagos', false);
});

it('gives a business page its own title, description and LocalBusiness data', function () {
    $response = $this->get(route('provider.show', $this->profile->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('seoTitle', 'Glow House: Hair salon in Lekki, Lagos'));

    $response->assertSee('<title inertia>Glow House: Hair salon in Lekki, Lagos - '.config('app.name').'</title>', false)
        ->assertSee('"@type":"BeautySalon"', false)
        ->assertSee('"name":"Silk press"', false)
        ->assertSee('Services: Silk press.', false);
});

it('tells search engines what Proxideck is on every page', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('"@type":"Organization"', false)
        ->assertSee('"@type":"WebSite"', false)
        ->assertSee('/favicon.svg', false);
});

it('serves the sitemap and llms.txt from an hour-long cache', function () {
    $this->get('/sitemap.xml')->assertOk();
    $this->get('/llms.txt')->assertOk();

    $this->profile->update(['business_name' => 'Renamed Studio']);

    $this->get('/llms.txt')->assertSee('Glow House')->assertDontSee('Renamed Studio');

    $this->travel(61)->minutes();

    $this->get('/llms.txt')->assertSee('Renamed Studio');
});
