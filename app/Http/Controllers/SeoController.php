<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Support\Seo;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    /**
     * Public pages that are always listed.
     *
     * @var list<string>
     */
    private const STATIC_ROUTES = ['home', 'explore.index', 'about', 'faqs', 'contact', 'terms', 'privacy-policy'];

    /**
     * Every public page search engines should know about, including each listed business.
     */
    public function sitemap(): Response
    {
        $pages = collect(self::STATIC_ROUTES)
            ->map(fn (string $name) => ['loc' => route($name), 'lastmod' => null, 'priority' => $name === 'home' ? '1.0' : '0.6']);

        $categories = Seo::listedBusinesses()->whereNotNull('category')->distinct()->pluck('category');
        $pages = $pages->merge($categories->map(fn (string $category) => [
            'loc' => route('explore.index', ['category' => $category]),
            'lastmod' => null,
            'priority' => '0.7',
        ]));

        Seo::listedBusinesses()
            ->select(['id', 'slug', 'updated_at'])
            ->orderBy('id')
            ->each(function (BusinessProfile $profile) use (&$pages) {
                $pages->push([
                    'loc' => route('provider.show', $profile->slug),
                    'lastmod' => $profile->updated_at?->toAtomString(),
                    'priority' => '0.8',
                ]);
            });

        return response()
            ->view('seo.sitemap', ['pages' => $pages])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /**
     * Crawl rules. Search and AI crawlers are welcome on public pages, never on private ones.
     */
    public function robots(): Response
    {
        $private = ['/admin', '/business', '/dashboard', '/appointments', '/wallet', '/settings', '/onboarding', '/notifications', '/api/', '/login', '/register', '/become-provider', '/widget/'];

        $lines = ['User-agent: *', 'Allow: /'];
        foreach ($private as $path) {
            $lines[] = "Disallow: {$path}";
        }

        foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'PerplexityBot', 'Google-Extended', 'Applebot-Extended'] as $agent) {
            $lines[] = '';
            $lines[] = "User-agent: {$agent}";
            $lines[] = 'Allow: /';
            foreach ($private as $path) {
                $lines[] = "Disallow: {$path}";
            }
        }

        $lines[] = '';
        $lines[] = 'Sitemap: '.route('seo.sitemap');

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /**
     * A plain summary for AI assistants (llmstxt.org), so they can describe and recommend Proxideck accurately.
     */
    public function llms(): Response
    {
        $businesses = Seo::listedBusinesses()
            ->select(['business_name', 'slug', 'category', 'city', 'state'])
            ->latest('updated_at')
            ->limit(100)
            ->get();

        return response()
            ->view('seo.llms', [
                'businesses' => $businesses,
                'categories' => $businesses->pluck('category')->filter()->unique()->map(fn (string $category) => Seo::categoryLabel($category))->filter()->sort()->values(),
                'payAtVisit' => ! config('features.online_payments'),
            ])
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
