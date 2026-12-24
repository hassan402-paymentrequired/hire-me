<?php

namespace App\Support;

use App\Models\BusinessProfile;
use App\Support\Subscriptions\SubscriptionFeature;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Search and AI-crawler metadata. Rendered by the Blade shell, so it is there even without JavaScript.
 */
class Seo
{
    public const DEFAULT_TITLE = 'Proxideck: Book trusted artisans near you in Nigeria';

    public const DEFAULT_DESCRIPTION = 'Book hair, nails, barbers, makeup, cleaners and technicians near you in Nigeria. See real prices and reviews from ID-verified pros, pick a time and book in seconds.';

    /**
     * Schema.org data that describes Proxideck itself, on every page.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function siteSchema(): array
    {
        $home = route('home');

        return [
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                '@id' => $home.'#organization',
                'name' => config('app.name'),
                'url' => $home,
                'logo' => asset('brand/app-icon/proxideck-app-icon-512.png'),
                'description' => self::DEFAULT_DESCRIPTION,
                'areaServed' => ['@type' => 'Country', 'name' => 'Nigeria'],
                'sameAs' => array_values(array_filter([
                    config('app.twitter_handle') ? 'https://x.com/'.ltrim((string) config('app.twitter_handle'), '@') : null,
                ])),
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                '@id' => $home.'#website',
                'name' => config('app.name'),
                'url' => $home,
                'publisher' => ['@id' => $home.'#organization'],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => [
                        '@type' => 'EntryPoint',
                        'urlTemplate' => route('explore.index').'?search={search_term_string}',
                    ],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ];
    }

    /**
     * Title, description, share image and LocalBusiness schema for a business profile page.
     *
     * @param  Collection<int, \App\Models\Service>  $services
     * @return array{pageTitle: string, shortTitle: string, metaDescription: string, ogTitle: string, ogDescription: string, ogImage: string|null, twitterTitle: string, twitterDescription: string, twitterImage: string|null, pageSchema: array<string, mixed>, robots?: string}
     */
    public static function forBusiness(BusinessProfile $profile, Collection $services, float $rating, int $reviewsCount, ?string $imageUrl): array
    {
        $category = self::categoryLabel($profile->category);
        $area = collect([$profile->city, $profile->state])->filter()->unique()->implode(', ');
        $topServices = $services->take(3)->pluck('name')->implode(', ');

        $kind = trim(($category ?: 'Book').($area ? ' in '.$area : ''));
        $title = $category || $area ? "{$profile->business_name}: {$kind}" : $profile->business_name;
        $description = Str::limit(trim(collect([
            $category || $area ? "{$kind}." : null,
            $topServices ? "Services: {$topServices}." : null,
            $reviewsCount > 0 ? "Rated {$rating}/5 from {$reviewsCount} ".Str::plural('review', $reviewsCount).'.' : null,
            'Book online on '.config('app.name').'.',
            $profile->description ? strip_tags((string) $profile->description) : null,
        ])->filter()->implode(' ')), 158);

        $prices = $services->pluck('price')->filter(fn ($price) => (float) $price > 0)->map(fn ($price) => (float) $price);

        $schema = array_filter([
            '@context' => 'https://schema.org',
            '@type' => self::schemaTypeFor($profile->category),
            '@id' => route('provider.show', $profile->slug).'#business',
            'name' => $profile->business_name,
            'url' => route('provider.show', $profile->slug),
            'description' => $profile->description ? Str::limit(strip_tags((string) $profile->description), 300) : null,
            'image' => $imageUrl,
            'telephone' => $profile->phone,
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $profile->address,
                'addressLocality' => $profile->city,
                'addressRegion' => $profile->state,
                'addressCountry' => 'NG',
            ]),
            'geo' => $profile->latitude && $profile->longitude ? [
                '@type' => 'GeoCoordinates',
                'latitude' => (float) $profile->latitude,
                'longitude' => (float) $profile->longitude,
            ] : null,
            'priceRange' => $prices->isNotEmpty() ? '₦'.number_format($prices->min()).' – ₦'.number_format($prices->max()) : null,
            'currenciesAccepted' => 'NGN',
            'aggregateRating' => $reviewsCount > 0 ? [
                '@type' => 'AggregateRating',
                'ratingValue' => $rating,
                'reviewCount' => $reviewsCount,
                'bestRating' => 5,
            ] : null,
            'makesOffer' => $services->take(20)->map(fn ($service) => array_filter([
                '@type' => 'Offer',
                'price' => (float) $service->price > 0 ? (float) $service->price : null,
                'priceCurrency' => 'NGN',
                'itemOffered' => array_filter([
                    '@type' => 'Service',
                    'name' => $service->name,
                    'description' => $service->description ? Str::limit(strip_tags((string) $service->description), 200) : null,
                ]),
            ]))->values()->all() ?: null,
            'potentialAction' => [
                '@type' => 'ReserveAction',
                'target' => route('marketplace.booking', $profile->slug),
            ],
        ], fn ($value) => $value !== null);

        return [
            'pageTitle' => "{$title} - ".config('app.name'),
            'shortTitle' => $title,
            'metaDescription' => $description,
            'ogTitle' => $title,
            'ogDescription' => $description,
            'ogImage' => $imageUrl,
            'twitterTitle' => $title,
            'twitterDescription' => $description,
            'twitterImage' => $imageUrl,
            'pageSchema' => $schema,
            ...($profile->is_demo ? ['robots' => 'noindex, nofollow'] : []),
        ];
    }

    /**
     * Businesses that may appear in search: set up and able to take bookings.
     *
     * @return Builder<BusinessProfile>
     */
    public static function listedBusinesses(): Builder
    {
        return BusinessProfile::query()
            ->whereNotNull('slug')
            ->where('has_onboarded', true)
            ->whereHas('user', fn (Builder $user) => SubscriptionFeature::scopeToBookableProviders($user->where('role', 'provider')));
    }

    public static function categoryLabel(?string $category): string
    {
        return match ($category) {
            null, '', 'other' => '',
            'barbing' => 'Barber',
            'salon' => 'Hair salon',
            'nails' => 'Nail salon',
            'makeup' => 'Makeup artist',
            'spa-massage' => 'Spa & massage',
            default => Str::headline($category),
        };
    }

    /**
     * The closest schema.org business type, so search engines know what the place is.
     */
    private static function schemaTypeFor(?string $category): string
    {
        return match ($category) {
            'salon', 'beauty-personal-care', 'makeup' => 'BeautySalon',
            'barbing' => 'HairSalon',
            'nails' => 'NailSalon',
            'spa-massage', 'health-wellness' => 'DaySpa',
            'fitness-training' => 'ExerciseGym',
            'cleaning' => 'HomeAndConstructionBusiness',
            'plumbing' => 'Plumber',
            'electrical-repairs' => 'Electrician',
            'car-repairs' => 'AutoRepair',
            'legal-services' => 'LegalService',
            'events-photography', 'videography' => 'ProfessionalService',
            default => 'LocalBusiness',
        };
    }
}
