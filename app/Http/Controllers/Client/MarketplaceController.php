<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProviderGalleryItemResource;
use App\Models\Appointment;
use App\Models\BusinessProfile;
use App\Models\ClientAddress;
use App\Models\FavouriteBusiness;
use App\Models\ProviderGalleryImage;
use App\Models\ProviderGalleryItem;
use App\Models\Service;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\WorkHour;
use App\Services\BookingQuoteService;
use App\Services\BookingWaitlistService;
use App\Services\ProviderProfileService;
use App\Support\ProviderSettings;
use App\Support\Seo;
use App\Support\ServiceDeliveryMode;
use App\Support\Subscriptions\SubscriptionFeature;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class MarketplaceController extends Controller
{
    private function bookingEligibilityForProvider(User $provider): array
    {
        $user = auth()->user();

        if (! $user) {
            return [
                'canBook' => true,
                'bookingBlockedReason' => null,
            ];
        }

        if (! $user->canBookProvider($provider)) {
            return [
                'canBook' => false,
                'bookingBlockedReason' => 'You cannot book your own business or a provider workspace you belong to.',
            ];
        }

        return [
            'canBook' => true,
            'bookingBlockedReason' => null,
        ];
    }

    public function index()
    {
        // Get all verified providers with their business profiles and services
        $providers = User::whereHas('businessProfile')
            ->where('is_verified', true) // Only show verified providers
            ->tap(fn ($providers) => SubscriptionFeature::scopeToBookableProviders($providers))
            ->with([
                'businessProfile',
                'services' => function ($query) {
                    $query->where('status', 'active');
                },
            ])
            ->get()
            ->map(function ($provider) {
                return [
                    'id' => $provider->id,
                    'name' => $provider->name,
                    'isVerified' => (bool) $provider->is_verified,
                    'businessName' => $provider->businessProfile->business_name,
                    'slug' => $provider->businessProfile->slug,
                    'description' => $provider->businessProfile->description,
                    'address' => $provider->businessProfile->address,
                    'latitude' => $provider->businessProfile->latitude,
                    'longitude' => $provider->businessProfile->longitude,
                    'servicesCount' => $provider->services->count(),
                    'services' => $provider->services->take(3)->map(fn ($s) => $s->name),
                ];
            });

        return Inertia::render('marketplace/index', [
            'providers' => $providers,
        ]);
    }

    public function show(string $slug, ProviderProfileService $profileService)
    {
        $businessProfile = BusinessProfile::where('slug', $slug)->firstOrFail();

        $provider = $businessProfile->user()
            ->with([
                'services' => function ($query) {
                    $query->where('status', 'active')->with('serviceCategory');
                },
            ])
            ->firstOrFail();

        $dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $workHoursData = \App\Models\WorkHour::where('provider_id', $provider->id)
            ->get()
            ->groupBy('day_of_week');

        $workHours = collect($dayNames)->mapWithKeys(function ($dayName) use ($workHoursData) {
            // Access by day name string, not numeric index
            $hours = $workHoursData->get($dayName, collect());
            $openHours = $hours->where('is_closed', false);

            if ($openHours->isEmpty()) {
                return [$dayName => ['isOpen' => false]];
            }

            return [
                $dayName => [
                    'isOpen' => true,
                    'hours' => $openHours->map(fn ($h) => [
                        'start' => Carbon::parse($h->start_time)->format('g:i A'),
                        'end' => Carbon::parse($h->end_time)->format('g:i A'),
                    ])->values()->toArray(),
                ],
            ];
        });

        // Get reviews
        $reviews = \App\Models\Review::where('provider_id', $provider->id)
            ->with(['client:id,name', 'appointment:id,service_id', 'appointment.service:id,name'])
            ->latest()
            ->get();

        $canReview = false;
        $isFavourite = false;
        $bookingEligibility = $this->bookingEligibilityForProvider($provider);
        $deliverySettings = ProviderSettings::forBooking($businessProfile->settings ?? []);
        $serviceDeliveryMode = ServiceDeliveryMode::resolve($deliverySettings);

        if (auth()->check()) {
            $canReview = Appointment::where('client_id', auth()->id())
                ->where('provider_id', $provider->id)
                ->where('status', 'completed')
                ->whereDoesntHave('review')
                ->exists();
            $isFavourite = FavouriteBusiness::query()->where('user_id', auth()->id())->where('business_profile_id', $businessProfile->id)->exists();
        }

        // Calculate years in business from business profile creation date
        $yearsInBusiness = $businessProfile->created_at
            ? round($businessProfile->created_at->diffInYears(now()), 1)
            : 0;

        // Active team members that accepted the invite. If missing (older providers), default to 1 (the provider).
        $teamMembersCount = TeamMember::query()
            ->where('provider_id', $provider->id)
            ->where('is_active', true)
            ->whereNotNull('accepted_at')
            ->count();

        // Calculate total service hours
        $totalServiceHours = $provider->services->sum('duration_minutes') / 60;

        $nearbyProviders = collect();
        if (! empty($businessProfile->category)) {
            $targetLat = $businessProfile->latitude ? (float) $businessProfile->latitude : null;
            $targetLng = $businessProfile->longitude ? (float) $businessProfile->longitude : null;

            $nearbyQuery = User::query()
                ->select([
                    'users.id',
                    'users.name',
                    'users.is_verified',
                ])
                ->where('users.is_verified', true)
                ->where('users.id', '!=', $provider->id)
                ->whereHas('services', fn ($q) => $q->where('status', 'active'))
                ->tap(fn ($providers) => SubscriptionFeature::scopeToBookableProviders($providers))
                ->join('business_profiles', 'users.id', '=', 'business_profiles.user_id')
                ->where('business_profiles.category', $businessProfile->category)
                ->addSelect([
                    'business_profiles.id as business_profile_id',
                    'business_profiles.business_name',
                    'business_profiles.slug',
                    'business_profiles.address',
                    'business_profiles.city',
                    'business_profiles.category',
                ])
                ->addSelect([
                    'avg_rating' => DB::table('reviews')
                        ->selectRaw('COALESCE(AVG(rating), 0)')
                        ->whereColumn('provider_id', 'users.id'),
                    'reviews_count' => DB::table('reviews')
                        ->selectRaw('COUNT(*)')
                        ->whereColumn('provider_id', 'users.id'),
                    'min_price' => DB::table('services')
                        ->selectRaw('MIN(price)')
                        ->whereColumn('provider_id', 'users.id')
                        ->where('status', 'active')
                        ->whereNull('deleted_at'),
                    'services_count' => DB::table('services')
                        ->selectRaw('COUNT(*)')
                        ->whereColumn('provider_id', 'users.id')
                        ->where('status', 'active')
                        ->whereNull('deleted_at'),
                    // Prefer logo, fallback to first image.
                    'image_path' => DB::table('business_images')
                        ->select('image_path')
                        ->whereColumn('business_profile_id', 'business_profiles.id')
                        ->orderByDesc('is_logo')
                        ->orderBy('id')
                        ->limit(1),
                    'is_available_today' => DB::table('work_hours')
                        ->selectRaw('COUNT(*)')
                        ->whereColumn('provider_id', 'users.id')
                        ->where('day_of_week', now()->format('l'))
                        ->where('is_closed', false)
                        ->whereNotNull('start_time')
                        ->whereNotNull('end_time'),
                ]);

            if ($targetLat && $targetLng) {
                $nearbyQuery
                    ->whereNotNull('business_profiles.latitude')
                    ->whereNotNull('business_profiles.longitude')
                    ->selectRaw('
                        (6371 * acos(
                            cos(radians(?))
                            * cos(radians(business_profiles.latitude))
                            * cos(radians(business_profiles.longitude) - radians(?))
                            + sin(radians(?))
                            * sin(radians(business_profiles.latitude))
                        )) AS distance
                    ', [$targetLat, $targetLng, $targetLat])
                    ->orderBy('distance', 'asc');
            } else {
                $nearbyQuery->orderByRaw('COALESCE(avg_rating, 0) DESC');
            }

            $nearbyProviders = $nearbyQuery
                ->limit(4)
                ->get()
                ->map(function ($row) {
                    $logoUrl = null;
                    if (! empty($row->image_path)) {
                        $logoUrl = \App\Services\FileUploadService::url($row->image_path, 'public');
                    }

                    return [
                        'id' => (string) $row->id,
                        'businessId' => (string) $row->business_profile_id,
                        'name' => (string) $row->name,
                        'businessName' => (string) $row->business_name,
                        'slug' => (string) $row->slug,
                        'address' => (string) $row->address,
                        'city' => (string) ($row->city ?? ''),
                        'isAvailableToday' => (int) ($row->is_available_today ?? 0) > 0,
                        'logo' => $logoUrl,
                        'distance' => property_exists($row, 'distance') ? (float) $row->distance : null,
                        'servicesCount' => (int) ($row->services_count ?? 0),
                        'rating' => isset($row->avg_rating) ? round((float) $row->avg_rating, 1) : 0,
                        'reviewsCount' => (int) ($row->reviews_count ?? 0),
                        'minPrice' => (float) ($row->min_price ?? 0),
                        'category' => (string) ($row->category ?? ''),
                        'isVerified' => (bool) $row->is_verified,
                    ];
                })
                ->values();
        }

        $images = $businessProfile->images->map(fn ($img) => [
            'url' => \App\Services\FileUploadService::url($img->image_path, 'public'),
            'isLogo' => $img->is_logo,
        ]);

        $logoImage = $businessProfile->images->firstWhere('is_logo', true);
        $logoUrl = $logoImage?->image_path
            ? \App\Services\FileUploadService::url($logoImage->image_path, 'public')
            : ($businessProfile->logo_path
                ? \App\Services\FileUploadService::url($businessProfile->logo_path, 'public')
                : null);

        // Latest gallery images for the profile teaser. The page shows up to four.
        $galleryImageQuery = ProviderGalleryImage::query()
            ->whereHas('galleryItem', function ($query) use ($provider, $businessProfile) {
                $query->where('provider_id', $provider->id)
                    ->where('business_profile_id', $businessProfile->id);
            });

        $galleryPreview = (clone $galleryImageQuery)
            ->latest('id')
            ->limit(4)
            ->get(['id', 'image_path'])
            ->map(fn (ProviderGalleryImage $image) => [
                'id' => (string) $image->id,
                'url' => \App\Services\FileUploadService::url($image->image_path, 'public')
                    ?? '/storage/'.ltrim((string) $image->image_path, '/'),
            ])
            ->values();

        $galleryTotal = (clone $galleryImageQuery)->count();

        $coverImage = null;

        $seo = Seo::forBusiness(
            $businessProfile,
            $provider->services,
            round((float) $reviews->avg('rating'), 1),
            $reviews->count(),
            ($coverImage ? \App\Services\FileUploadService::url($coverImage, 'public') : null) ?? $logoUrl,
        );

        return Inertia::render('marketplace/provider', [
            'provider' => [
                'id' => $provider->id,
                'name' => $provider->name,
                'avatar' => $provider->avatar,
                'logo' => $logoUrl,
                'isVerified' => (bool) $provider->is_verified,
                'businessId' => $businessProfile->id,
                'businessName' => $businessProfile->business_name,
                'address' => $businessProfile->address,
                'city' => $businessProfile->city,
                'state' => $businessProfile->state,
                'phone' => $businessProfile->phone,
                'slug' => $businessProfile->slug,
                'description' => $businessProfile->description,
                'category' => $businessProfile->category,
                'images' => $images,
                'rating' => $reviews->avg('rating') ? round($reviews->avg('rating'), 1) : 0,
                'reviews_count' => $reviews->count(),
                'can_review' => $canReview,
                'latitude' => $businessProfile->latitude,
                'longitude' => $businessProfile->longitude,
                'pending_appointment_id' => $canReview ? Appointment::where('client_id', auth()->id())
                    ->where('provider_id', $provider->id)
                    ->where('status', 'completed')
                    ->whereDoesntHave('review')
                    ->first()?->id : null,
                'years_in_business' => $yearsInBusiness,
                'team_members_count' => max(1, (int) $teamMembersCount),
                'total_service_hours' => round($totalServiceHours, 1),
                'canBook' => $bookingEligibility['canBook'],
                'bookingBlockedReason' => $bookingEligibility['bookingBlockedReason'],
                'city' => $businessProfile->city,
                'category' => $businessProfile->category,
                'cover' => $coverImage ? \App\Services\FileUploadService::url($coverImage, 'public') : null,
                'rating' => round((float) $provider->reviewsReceived()->avg('rating'), 1),
                'reviewsCount' => $provider->reviewsReceived()->count(),
                'serviceDeliveryMode' => $serviceDeliveryMode,
                'deliveryModeLabel' => ServiceDeliveryMode::clientLocationLabel($serviceDeliveryMode),
                'bookingCtaLabel' => ServiceDeliveryMode::bookingCtaLabel($serviceDeliveryMode),
                'autoConfirm' => (bool) ($deliverySettings['autoConfirm'] ?? false),
                'acceptsOnlinePayment' => (bool) ($deliverySettings['accept_online_payment'] ?? true),
                'acceptsOfflinePayment' => (bool) ($deliverySettings['accept_offline_booking'] ?? false),
                'busyFrom' => $profileService->busyFrom($provider, now()),
            ],
            'teamMembers' => $profileService->teamMembers($provider),
            'ratingBreakdown' => $profileService->ratingBreakdown($reviews),
            'services' => $provider->services->map(fn ($service) => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
                'duration_minutes' => $service->duration_minutes,
                'price' => $service->price,
                'price_is_starting' => (bool) $service->price_is_starting,
                'service_category_id' => $service->service_category_id,
                'service_category_name' => $service->serviceCategory?->name,
            ])->values(),
            'workHours' => $workHours,
            'reviews' => $reviews->map(fn ($r) => [
                'id' => $r->id,
                'client_name' => $r->client->name ?? 'Anonymous',
                'rating' => $r->rating,
                'comment' => $r->comment,
                'created_at' => $r->created_at->diffForHumans(),
                'date_label' => $r->created_at->format('D, j M'),
                'service_name' => $r->appointment?->service?->name,
            ]),
            'canEdit' => Auth::check(),
            'isFavourite' => $isFavourite,
            'favoriteBusinessIds' => auth()->check()
                ? FavouriteBusiness::query()
                    ->where('user_id', auth()->id())
                    ->pluck('business_profile_id')
                    ->all()
                : [],
            'nearbyProviders' => $nearbyProviders,
            'galleryPreview' => $galleryPreview,
            'galleryTotal' => $galleryTotal,
            'seoTitle' => $seo['shortTitle'],
        ])->withViewData($seo);
    }

    public function booking($slug, BookingWaitlistService $waitlist)
    {
        $businessProfile = BusinessProfile::where('slug', $slug)->firstOrFail();

        $provider = $businessProfile->user()
            ->with([
                'services' => function ($query) {
                    $query->where('status', 'active')
                        ->with('serviceCategory:id,name');
                },
            ])
            ->firstOrFail();

        if (! SubscriptionFeature::canAcceptBookings($provider)) {
            return redirect()->to(url()->previous(route('home')))
                ->with('error-toast', 'This business is not taking new bookings right now.');
        }

        $user = auth()->user();
        $clientAddresses = $user
            ? ClientAddress::query()
                ->where('user_id', $user->id)
                ->orderByDesc('is_active')
                ->latest()
                ->get([
                    'id',
                    'label',
                    'address',
                    'city',
                    'state',
                    'latitude',
                    'longitude',
                    'is_active',
                ])
            : collect();

        $managedProvider = $user?->managedProvider();
        $businessAddressOption = null;
        if ($managedProvider?->businessProfile?->address) {
            $businessAddressOption = [
                'label' => $managedProvider->businessProfile->business_name ?: 'Business address',
                'address' => $managedProvider->businessProfile->address,
                'city' => $managedProvider->businessProfile->city,
                'state' => $managedProvider->businessProfile->state,
                'latitude' => $managedProvider->businessProfile->latitude,
                'longitude' => $managedProvider->businessProfile->longitude,
            ];
        }

        $settings = ProviderSettings::forBooking($businessProfile->settings ?? []);
        $serviceDeliveryMode = ServiceDeliveryMode::resolve($settings);
        $teamMembers = TeamMember::query()
            ->where('provider_id', $provider->id)
            ->where('is_active', true)
            ->whereNotNull('accepted_at')
            ->with('user:id,name,email,avatar')
            ->get();
        $bookableTeamMembers = $teamMembers
            ->where('user_id', '!=', $provider->id)
            ->values();

        $bookingEligibility = $this->bookingEligibilityForProvider($provider);
        $coverImage = $businessProfile->images->where('is_logo', false)->first()?->image_path;

        $mostBookedServiceIds = $this->mostBookedServiceIds($provider->id);

        return Inertia::render('marketplace/booking', [
            'closedDays' => $this->closedWeekdays($provider->id),
            'popularHours' => $this->popularBookingHours($provider->id),
            'waitlistDates' => $user ? $waitlist->waitingDates($user, $provider->id) : [],
            'cancellationCutoffHours' => AppointmentController::changeCutoffHours(),
            'provider' => [
                'id' => $provider->id,
                'name' => $provider->name,
                'isVerified' => (bool) $provider->is_verified,
                'businessName' => $businessProfile->business_name,
                'address' => $businessProfile->address,
                'city' => $businessProfile->city,
                'category' => $businessProfile->category,
                'latitude' => $businessProfile->latitude !== null ? (float) $businessProfile->latitude : null,
                'longitude' => $businessProfile->longitude !== null ? (float) $businessProfile->longitude : null,
                'cover' => $coverImage ? \App\Services\FileUploadService::url($coverImage, 'public') : null,
                'rating' => round((float) $provider->reviewsReceived()->avg('rating'), 1),
                'reviewsCount' => $provider->reviewsReceived()->count(),
                'slug' => $businessProfile->slug,
                'logo' => $businessProfile->images->where('is_logo', true)->first()?->image_path
                    ? \App\Services\FileUploadService::url($businessProfile->images->where('is_logo', true)->first()->image_path, 'public')
                    : null,
                'canBook' => $bookingEligibility['canBook'],
                'bookingBlockedReason' => $bookingEligibility['bookingBlockedReason'],
                'serviceDeliveryMode' => $serviceDeliveryMode,
                'deliveryModeLabel' => ServiceDeliveryMode::clientLocationLabel($serviceDeliveryMode),
            ],
            'services' => $provider->services->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
                'duration' => $service->duration_minutes,
                'price' => $service->price,
                'categoryId' => $service->service_category_id,
                'categoryName' => $service->serviceCategory?->name,
                'isMostBooked' => in_array($service->id, $mostBookedServiceIds, true),
            ])->values(),
            'clientAddresses' => $clientAddresses,
            'businessAddressOption' => $businessAddressOption,
            'teamMembers' => $bookableTeamMembers->count() > 0
                ? $bookableTeamMembers->map(fn ($member) => [
                    'id' => $member->id,
                    'name' => $member->user?->name,
                    'email' => $member->user?->email,
                    'role' => $member->role,
                    'avatar' => $member->user?->avatar ?? null,
                ])->values()
                : [],
            'settings' => [
                'advanceBooking' => $settings['advanceBooking'] ?? '30', // days
                'minNotice' => $settings['minNotice'] ?? null, // hours
                'allowSameDay' => $settings['allowSameDay'] ?? false,
                'autoConfirm' => $settings['autoConfirm'] ?? $settings['auto_confirm'] ?? false,
                'allowOffHoursRequests' => $settings['allowOffHoursRequests'] ?? false,
                'max_bookings_per_week' => $settings['max_bookings_per_week'] ?? null,
                'max_bookings_per_month' => $settings['max_bookings_per_month'] ?? null,
                'accept_online_payment' => $settings['accept_online_payment'] ?? true,
                'accept_offline_booking' => $settings['accept_offline_booking'] ?? false,
                'offers_home_service' => $settings['offers_home_service'] ?? false,
                'service_delivery_mode' => $serviceDeliveryMode,
                'home_service_fee' => BookingQuoteService::homeServiceFee($settings),
            ],
            'recurringDiscountPercent' => (float) config('booking.recurring_discount_percent', 10),
        ]);
    }

    public function gallery(Request $request, string $slug)
    {
        $businessProfile = BusinessProfile::where('slug', $slug)->firstOrFail();

        $provider = $businessProfile->user()->firstOrFail();

        $items = ProviderGalleryItem::query()
            ->where('provider_id', $provider->id)
            ->where('business_profile_id', $businessProfile->id)
            ->with('images')
            ->latest()
            ->paginate(6)
            ->withQueryString()
            ->through(fn (ProviderGalleryItem $item) => (new ProviderGalleryItemResource($item))->toArray($request));

        return Inertia::render('marketplace/gallery', [
            'provider' => [
                'id' => $provider->id,
                'name' => $provider->name,
                'businessName' => $businessProfile->business_name,
                'slug' => $businessProfile->slug,
                'logo' => $businessProfile->images->where('is_logo', true)->first()?->image_path
                    ? \App\Services\FileUploadService::url($businessProfile->images->where('is_logo', true)->first()->image_path, 'public')
                    : null,
            ],
            // Required for @inertiajs/react <InfiniteScroll /> to track/restore scroll state.
            'items' => Inertia::scroll(fn () => $items),
        ]);
    }

    /**
     * Weekdays the provider doesn't work, e.g. ['Sunday'].
     *
     * @return array<int, string>
     */
    private function closedWeekdays(string $providerId): array
    {
        $openDays = WorkHour::query()
            ->where('provider_id', $providerId)
            ->where('is_closed', false)
            ->whereNotNull('start_time')
            ->pluck('day_of_week')
            ->unique();

        // No hours set up yet: don't block any day, the slots API decides.
        if ($openDays->isEmpty()) {
            return [];
        }

        return collect(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'])
            ->diff($openDays)
            ->values()
            ->all();
    }

    /**
     * Up to two services booked at least three times in the last 90 days, most booked first.
     *
     * @return array<int, string>
     */
    private function mostBookedServiceIds(string $providerId): array
    {
        return DB::table('appointment_services')
            ->join('appointments', 'appointments.id', '=', 'appointment_services.appointment_id')
            ->where('appointments.provider_id', $providerId)
            ->where('appointments.status', '!=', 'cancelled')
            ->where('appointments.start_time', '>=', now()->subDays(90))
            ->groupBy('appointment_services.service_id')
            ->havingRaw('COUNT(*) >= 3')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(2)
            ->pluck('appointment_services.service_id')
            ->all();
    }

    /**
     * The hours of day customers book most often (last 90 days), e.g. [11, 14].
     *
     * @return array<int, int>
     */
    private function popularBookingHours(string $providerId): array
    {
        return Appointment::query()
            ->where('provider_id', $providerId)
            ->where('status', '!=', 'cancelled')
            ->where('start_time', '>=', now()->subDays(90))
            ->get(['start_time'])
            ->countBy(fn (Appointment $appointment): int => $appointment->start_time->hour)
            ->filter(fn (int $count): bool => $count >= 3)
            ->sortDesc()
            ->keys()
            ->take(2)
            ->values()
            ->all();
    }
}
