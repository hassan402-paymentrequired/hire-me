<?php

namespace App\Http\Controllers\Provider\Business;

use App\Http\Controllers\Controller;
use App\Models\BusinessImage;
use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\FavouriteBusiness;
use App\Models\PromoCode;
use App\Models\ProviderServiceCategory;
use App\Models\User;
use App\Support\ProviderSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class BusinessController extends Controller
{
    private function managedProvider()
    {
        return auth_user();
    }

    private function managedBusinessProfile(): ?BusinessProfile
    {
        return $this->managedProvider()?->businessProfile;
    }

    /**
     * Older onboarding stored listing photos as logos; reclassify them as banners.
     */
    private function healLegacyListingPhotos(BusinessProfile $profile): void
    {
        if ($profile->images()->where('is_logo', false)->exists()) {
            return;
        }

        $misclassified = $profile->images()->where('is_logo', true)->get();

        if ($misclassified->isEmpty()) {
            return;
        }

        foreach ($misclassified as $image) {
            $image->update(['is_logo' => false]);
        }

        $misclassifiedPaths = $misclassified->pluck('image_path');

        if ($profile->logo_path && $misclassifiedPaths->contains($profile->logo_path)) {
            $profile->update(['logo_path' => null]);
        }
    }

    public function businessHours()
    {
        return Inertia::render('provider/business/hours/index', $this->businessHoursPayload());
    }

    public function businessHoursHolidays()
    {
        return Inertia::render('provider/business/hours/holidays', $this->businessHoursPayload());
    }

    protected function businessHoursPayload(): array
    {
        $provider = $this->managedProvider();
        $businessProfile = $this->managedBusinessProfile();
        $settings = ProviderSettings::resolve($businessProfile?->settings);

        $schedule = \App\Models\WorkHour::weeklyScheduleFor($provider?->id);

        return [
            'initialSchedule' => $schedule,
            'initialHolidays' => $settings['holidays'] ?? [],
        ];
    }

    public function updateBusinessHours(\Illuminate\Http\Request $request)
    {
        $this->syncBusinessHours($request);

        return back()->with('success-toast', 'Weekly schedule updated successfully.');
    }

    public function updateBusinessHourHolidays(\Illuminate\Http\Request $request)
    {
        $profile = $this->managedBusinessProfile();

        if (! $profile) {
            return back()->with('error-toast', 'Business profile not found.');
        }

        $currentSettings = $profile->settings ?? [];
        $profile->settings = array_merge($currentSettings, [
            'holidays' => $request->holidays,
        ]);
        $profile->save();

        return back()->with('success-toast', 'Holiday schedule updated successfully.');
    }

    protected function syncBusinessHours(Request $request): void
    {
        $provider = $this->managedProvider();

        \App\Models\WorkHour::where('provider_id', $provider?->id)->delete();

        if ($request->schedule) {
            foreach ($request->schedule as $day => $data) {
                if (empty($data['isOpen']) || $data['isOpen'] === false) {
                    \App\Models\WorkHour::create([
                        'provider_id' => $provider?->id,
                        'day_of_week' => $day,
                        'is_closed' => true,
                    ]);
                } else {
                    if (! empty($data['shifts'])) {
                        foreach ($data['shifts'] as $shift) {
                            \App\Models\WorkHour::create([
                                'provider_id' => $provider?->id,
                                'day_of_week' => $day,
                                'start_time' => $shift['start'],
                                'end_time' => $shift['end'],
                                'breaks' => $shift['breaks'] ?? [],
                                'is_closed' => false,
                            ]);
                        }
                    }
                }
            }
        }
    }

    public function services(Request $request)
    {
        $provider = $this->managedProvider();
        $profile = $this->managedBusinessProfile();
        $search = trim((string) $request->get('search', ''));
        $categoryFilter = (string) $request->get('category', '');

        $services = $provider->services()
            ->with(['category', 'serviceCategory'])
            ->addSelect(['bookings_this_month' => $this->bookingsThisMonthSubquery()])
            ->when($categoryFilter !== '', fn ($query) => $query->where('service_category_id', $categoryFilter))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $allServices = $provider->services()
            ->select(['id', 'name', 'status', 'service_category_id'])
            ->addSelect(['bookings_this_month' => $this->bookingsThisMonthSubquery()])
            ->get();
        $serviceCategories = $provider->serviceCategories()->withCount('services')->get();

        $businessCategory = null;
        if ($profile?->category) {
            $businessCategory = \App\Models\Category::where('slug', $profile->category)
                ->first(['id', 'name', 'slug'])
                ?->only(['id', 'name', 'slug']);
        }

        $mostBookedService = $allServices
            ->filter(fn ($service) => $service->bookings_this_month > 0)
            ->sortByDesc('bookings_this_month')
            ->first();

        return Inertia::render('provider/business/services/index', [
            'services' => $services->through(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'description' => $s->description,
                'price' => $s->price,
                'price_is_starting' => (bool) $s->price_is_starting,
                'duration_minutes' => $s->duration_minutes,
                'category_id' => $s->category_id,
                'category_name' => $s->category?->name,
                'service_category_id' => $s->service_category_id,
                'service_category_name' => $s->serviceCategory?->name,
                'status' => $s->status,
                'bookings_this_month' => (int) $s->bookings_this_month,
            ]),
            'businessCategory' => $businessCategory,
            'serviceCategories' => $serviceCategories->map(fn ($category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'services_count' => $category->services_count,
            ]),
            'filters' => [
                'search' => $search,
                'category' => $categoryFilter,
            ],
            'stats' => [
                'totalServices' => $allServices->count(),
                'activeServices' => $allServices->where('status', 'active')->count(),
                'inactiveServices' => $allServices->where('status', 'inactive')->count(),
                'mostBooked' => $mostBookedService ? [
                    'name' => $mostBookedService->name,
                    'bookings' => (int) $mostBookedService->bookings_this_month,
                ] : null,
            ],
        ]);
    }

    /**
     * Counts this month's bookings of a service, including bookings where it is one of several services.
     */
    private function bookingsThisMonthSubquery(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\Appointment::query()
            ->selectRaw('COUNT(*)')
            ->where('appointments.status', '!=', 'cancelled')
            ->where('appointments.start_time', '>=', now()->startOfMonth())
            ->where(fn ($query) => $query
                ->whereColumn('appointments.service_id', 'services.id')
                ->orWhereExists(fn ($pivot) => $pivot
                    ->selectRaw('1')
                    ->from('appointment_services')
                    ->whereColumn('appointment_services.appointment_id', 'appointments.id')
                    ->whereColumn('appointment_services.service_id', 'services.id')));
    }

    public function storeService(\Illuminate\Http\Request $request)
    {
        $provider = $this->managedProvider();

        $request->validate([
            'service_category_id' => [
                'required',
                Rule::exists('provider_service_categories', 'id')->where(
                    fn ($query) => $query->where('provider_id', $provider->id)
                ),
            ],
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0|max:100000000',
            'price_is_starting' => 'nullable|boolean',
            'duration_minutes' => 'required|integer|min:5|max:1440',
            'description' => 'nullable|string|max:1000',
            'status' => 'nullable|in:active,inactive',
        ]);

        $profile = $this->managedBusinessProfile();
        $categoryId = null;
        if ($profile?->category) {
            $categoryId = \App\Models\Category::where('slug', $profile->category)->value('id');
        }
        if (! $categoryId) {
            return back()->withErrors([
                'category_id' => 'Please set a valid business category in your business profile first.',
            ]);
        }

        \App\Models\Service::create([
            'provider_id' => $provider->id,
            'category_id' => $categoryId,
            'service_category_id' => $request->service_category_id,
            'name' => $request->name,
            'description' => $request->description,
            'price' => $request->price,
            'price_is_starting' => $request->boolean('price_is_starting'),
            'duration_minutes' => $request->duration_minutes,
            'status' => $request->input('status', 'active'),
        ]);

        return back()->with('success-toast', 'Service created successfully.');
    }

    public function updateService(\Illuminate\Http\Request $request, $id)
    {
        $service = \App\Models\Service::where('provider_id', $this->managedProvider()->id)->findOrFail($id);

        $request->validate([
            'service_category_id' => [
                'required',
                Rule::exists('provider_service_categories', 'id')->where(
                    fn ($query) => $query->where('provider_id', $this->managedProvider()->id)
                ),
            ],
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0|max:100000000',
            'price_is_starting' => 'nullable|boolean',
            'duration_minutes' => 'required|integer|min:5|max:1440',
            'description' => 'nullable|string|max:1000',
            'status' => 'nullable|in:active,inactive',
        ]);

        $service->update($request->only([
            'service_category_id',
            'name',
            'description',
            'price',
            'duration_minutes',
        ]) + [
            'price_is_starting' => $request->boolean('price_is_starting', (bool) $service->price_is_starting),
            'status' => $request->input('status', $service->status),
        ]);

        return back()->with('success-toast', 'Service updated successfully.');
    }

    public function toggleServiceStatus($id)
    {
        $service = \App\Models\Service::where('provider_id', $this->managedProvider()->id)->findOrFail($id);
        $service->status = $service->status === 'active' ? 'inactive' : 'active';
        $service->save();

        return back()->with('success-toast', $service->status === 'active'
            ? "'{$service->name}' is now bookable."
            : "'{$service->name}' is hidden from clients.");
    }

    public function destroyService($id)
    {
        $service = \App\Models\Service::where('provider_id', $this->managedProvider()->id)->findOrFail($id);
        $name = $service->name;

        // Hide it first, so queries that only look at active services skip it too.
        $service->update(['status' => 'inactive']);
        $service->delete();

        return back()->with('success-toast', "'{$name}' was removed. Past bookings keep their history.");
    }

    public function storeServiceCategory(Request $request)
    {
        $provider = $this->managedProvider();

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('provider_service_categories', 'name')->where(
                    fn ($query) => $query->where('provider_id', $provider->id)
                ),
            ],
        ]);

        ProviderServiceCategory::create([
            'provider_id' => $provider->id,
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(5)),
        ]);

        return back()->with('success-toast', 'Service category created successfully.');
    }

    public function updateServiceCategory(Request $request, $id)
    {
        $provider = $this->managedProvider();
        $category = ProviderServiceCategory::where('provider_id', $provider->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('provider_service_categories', 'name')
                    ->where(fn ($query) => $query->where('provider_id', $provider->id))
                    ->ignore($category->id),
            ],
        ]);

        $category->update([
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(5)),
        ]);

        return back()->with('success-toast', 'Service category updated successfully.');
    }

    public function destroyServiceCategory($id)
    {
        $provider = $this->managedProvider();
        $category = ProviderServiceCategory::where('provider_id', $provider->id)
            ->withCount('services')
            ->findOrFail($id);

        if ($category->services_count > 0) {
            return back()->withErrors([
                'service_category_id' => 'Move or remove services in this category before deleting it.',
            ]);
        }

        $category->delete();

        return back()->with('success-toast', 'Service category deleted successfully.');
    }

    public function analytics(Request $request)
    {
        $provider = $this->managedProvider();
        $range = in_array($request->get('range'), ['this_week', 'this_month', 'this_year'], true)
            ? $request->get('range')
            : 'this_year';

        $now = \Carbon\CarbonImmutable::now();
        $start = match ($range) {
            'this_week' => $now->startOfWeek(),
            'this_month' => $now->startOfMonth(),
            default => $now->startOfYear(),
        };
        $previousStart = match ($range) {
            'this_week' => $start->subWeek(),
            'this_month' => $start->subMonthNoOverflow(),
            default => $start->subYear(),
        };
        $current = [$start, $now];
        $previous = [$previousStart, $previousStart->add($start->diff($now))];

        $inWindow = fn (array $window) => $provider->appointmentsAsProvider()->whereBetween('start_time', $window);
        $earnedStatuses = ['completed', 'pending_completion'];

        $periodTotals = function (array $window) use ($inWindow, $earnedStatuses): array {
            $rows = $inWindow($window)->get(['status', 'price']);
            $all = $rows->count();
            $cancelled = $rows->where('status', 'cancelled')->count();

            return [
                'revenue' => (float) $rows->whereIn('status', $earnedStatuses)->sum('price'),
                'bookings' => $all - $cancelled,
                'all' => $all,
                'cancel_rate' => $all > 0 ? round($cancelled / $all * 100, 1) : 0.0,
            ];
        };

        $currentTotals = $periodTotals($current);
        $previousTotals = $periodTotals($previous);
        $percentChange = fn (float|int $currentValue, float|int $previousValue): ?float => $previousValue > 0
            ? round(($currentValue - $previousValue) / $previousValue * 100, 1)
            : null;

        $active = $inWindow($current)
            ->where('status', '!=', 'cancelled')
            ->get(['id', 'service_id', 'status', 'price', 'start_time', 'client_id', 'client_email', 'service_address_city', 'service_address_state']);

        $statusCounts = $inWindow($current)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $topServices = $active
            ->groupBy('service_id')
            ->map(fn ($rows, $serviceId) => [
                'service_id' => $serviceId,
                'bookings' => $rows->count(),
                'revenue' => (float) $rows->whereIn('status', $earnedStatuses)->sum('price'),
            ])
            ->sortBy([['bookings', 'desc'], ['revenue', 'desc']])
            ->take(5)
            ->values();
        $serviceNames = \App\Models\Service::withTrashed()
            ->whereIn('id', $topServices->pluck('service_id'))
            ->pluck('name', 'id');

        $hourCounts = $active->countBy(fn ($appointment) => (int) $appointment->start_time->format('G'));

        $clientBookings = $active
            ->map(fn ($appointment) => $appointment->client_id ?? ($appointment->client_email ? strtolower($appointment->client_email) : null))
            ->filter()
            ->countBy();

        $reviews = \App\Models\Review::where('provider_id', $provider->id)
            ->whereBetween('created_at', $current)
            ->pluck('rating');
        $reviewCount = $reviews->count();
        $sentimentShare = fn (int $count): int => $reviewCount > 0 ? (int) round($count / $reviewCount * 100) : 0;
        $positive = $reviews->filter(fn ($rating) => $rating >= 4)->count();
        $neutral = $reviews->filter(fn ($rating) => (int) $rating === 3)->count();
        $negative = $reviews->filter(fn ($rating) => $rating <= 2)->count();

        $areas = $active
            ->map(fn ($appointment) => $appointment->service_address_city ?: $appointment->service_address_state)
            ->filter()
            ->countBy()
            ->sortDesc()
            ->take(5);

        return Inertia::render('provider/business/analytics', [
            'range' => $range,
            'metrics' => [
                'revenue' => $currentTotals['revenue'],
                'revenueChange' => $percentChange($currentTotals['revenue'], $previousTotals['revenue']),
                'bookings' => $currentTotals['bookings'],
                'bookingsChange' => $percentChange($currentTotals['bookings'], $previousTotals['bookings']),
                'cancelRate' => $currentTotals['cancel_rate'],
                'cancelRateChange' => $previousTotals['all'] > 0 ? round($currentTotals['cancel_rate'] - $previousTotals['cancel_rate'], 1) : null,
            ],
            'revenueData' => $this->revenueBuckets($provider, $range, $start, $now, $earnedStatuses),
            'bookingOutcomes' => [
                'received' => (int) $statusCounts->sum(),
                'confirmed' => (int) $statusCounts->only(['confirmed', 'pending_completion', 'completed'])->sum(),
                'completed' => (int) $statusCounts->only($earnedStatuses)->sum(),
                'cancelled' => (int) ($statusCounts['cancelled'] ?? 0),
            ],
            'topServices' => $topServices->map(fn (array $row) => [
                'name' => $serviceNames[$row['service_id']] ?? 'Removed service',
                'bookings' => $row['bookings'],
                'revenue' => $row['revenue'],
            ]),
            'peakHours' => collect(range(0, 23))->map(fn (int $hour) => [
                'hour' => $hour,
                'display' => \Carbon\Carbon::createFromTime($hour)->format('g A'),
                'bookings' => (int) ($hourCounts[$hour] ?? 0),
            ]),
            'retentionMetrics' => [
                'unique_clients' => $clientBookings->count(),
                'returning_clients' => $clientBookings->filter(fn ($count) => $count > 1)->count(),
                'retention_rate' => $clientBookings->count() > 0
                    ? round($clientBookings->filter(fn ($count) => $count > 1)->count() / $clientBookings->count() * 100, 1)
                    : 0,
                'repeat_bookings' => $clientBookings->sum(fn ($count) => $count - 1),
            ],
            'sentimentData' => [
                'total' => $reviewCount,
                'average_rating' => $reviewCount > 0 ? round((float) $reviews->avg(), 1) : 0,
                'positive' => ['count' => $positive, 'share' => $sentimentShare($positive)],
                'neutral' => ['count' => $neutral, 'share' => $sentimentShare($neutral)],
                'negative' => ['count' => $negative, 'share' => $sentimentShare($negative)],
            ],
            'geographicData' => $areas->map(fn (int $bookings, string $location) => [
                'location' => $location,
                'bookings' => $bookings,
            ])->values(),
        ]);
    }

    /**
     * Money earned from completed visits, bucketed by day, week or month across the whole period.
     *
     * @param  list<string>  $earnedStatuses
     * @return \Illuminate\Support\Collection<int, array{label: string, value: float}>
     */
    private function revenueBuckets(User $provider, string $range, \Carbon\CarbonImmutable $start, \Carbon\CarbonImmutable $now, array $earnedStatuses): \Illuminate\Support\Collection
    {
        $earned = $provider->appointmentsAsProvider()
            ->whereIn('status', $earnedStatuses)
            ->whereBetween('start_time', [$start, $now])
            ->get(['start_time', 'price']);

        $buckets = match ($range) {
            'this_week' => collect(range(0, 6))->map(fn (int $day) => [
                'label' => $start->addDays($day)->format('D'),
                'from' => $start->addDays($day),
                'to' => $start->addDays($day)->endOfDay(),
            ]),
            'this_month' => collect(range(0, (int) ceil($start->daysInMonth / 7) - 1))->map(fn (int $week) => [
                'label' => $start->addDays($week * 7)->format('j M'),
                'from' => $start->addDays($week * 7),
                'to' => $start->addDays($week * 7 + 6)->endOfDay()->min($start->endOfMonth()),
            ]),
            default => collect(range(0, 11))->map(fn (int $month) => [
                'label' => $start->addMonths($month)->format('M'),
                'from' => $start->addMonths($month),
                'to' => $start->addMonths($month)->endOfMonth(),
            ]),
        };

        return $buckets->map(fn (array $bucket) => [
            'label' => $bucket['label'],
            'value' => (float) $earned
                ->filter(fn ($appointment) => $appointment->start_time->between($bucket['from'], $bucket['to']))
                ->sum('price'),
        ])->values();
    }

    public function settings()
    {
        $profile = $this->managedProvider()?->businessProfile()->with('images')->first();

        if ($profile) {
            $this->healLegacyListingPhotos($profile);
            $profile->load('images');
        }

        $categories = Category::orderBy('name')->get()->map(function ($category) {
            return [
                'value' => $category->slug,
                'label' => $category->name,
            ];
        });

        return Inertia::render('provider/business/settings/index', [
            'profile' => $profile ? [
                'id' => $profile->id,
                'slug' => $profile->slug,
                'business_name' => $profile->business_name,
                'description' => $profile->description,
                'phone' => $profile->phone,
                'category' => $profile->category,
                'address' => $profile->address,
                'city' => $profile->city,
                'state' => $profile->state,
                'zip_code' => $profile->zip_code,
                'latitude' => $profile->latitude,
                'longitude' => $profile->longitude,
                'logo_path' => ($logoImage = $profile->images->firstWhere('is_logo', true))
                    ? \App\Services\FileUploadService::url($logoImage->image_path, 'public')
                    : ($profile->logo_path
                        ? \App\Services\FileUploadService::url($profile->logo_path, 'public')
                        : null),
                'images' => $profile->images->map(fn ($img) => [
                    'id' => $img->id,
                    'path' => \App\Services\FileUploadService::url($img->image_path, 'public'),
                    'is_logo' => $img->is_logo,
                ]),
            ] : null,
            'categories' => $categories,
        ]);
    }

    public function settingsAdvanced()
    {
        $profile = $this->managedProvider()?->businessProfile()->first();

        return Inertia::render('provider/business/settings/advanced', [
            'profile' => $profile ? [
                'id' => $profile->id,
                'settings' => ProviderSettings::resolve($profile->settings ?? []),
            ] : null,
            'promoCodes' => PromoCode::query()
                ->where('provider_id', $this->managedProvider()?->id)
                ->latest()
                ->get()
                ->map(fn (PromoCode $promoCode): array => [
                    'id' => $promoCode->id,
                    'code' => $promoCode->code,
                    'discountType' => $promoCode->discount_type,
                    'discountValue' => (float) $promoCode->discount_value,
                    'maxUses' => $promoCode->max_uses,
                    'timesUsed' => $promoCode->times_used,
                    'expiresAt' => $promoCode->expires_at?->toDateString(),
                    'isActive' => $promoCode->is_active,
                    'isExpired' => $promoCode->isExpired(),
                ]),
        ]);
    }

    public function updateSettings(Request $request)
    {
        return $this->updateGeneralSettings($request);
    }

    /**
     * Save business details, location, logo and banner from the combined General settings page.
     */
    public function updateGeneralSettings(Request $request)
    {
        $profile = $this->managedBusinessProfile();

        $request->validate([
            'business_name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'category' => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'zip_code' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'logo' => 'nullable|image|max:5120',
            'new_images' => 'nullable|array',
            'new_images.*' => 'image|max:5120',
            'delete_image_ids' => 'nullable|array',
            'delete_image_ids.*' => 'exists:business_images,id',
        ]);

        if (! $profile) {
            return back()->with('error-toast', 'Business profile not found.');
        }

        $currentBannerCount = $profile->images()->where('is_logo', false)->count();
        $remainingBannerCount = max(0, $currentBannerCount - count($request->input('delete_image_ids', [])));

        if (($remainingBannerCount + count($request->file('new_images', []))) > 3) {
            return back()->withErrors([
                'new_images' => 'You can only keep up to 3 banner images at a time, excluding your logo.',
            ]);
        }

        try {
            DB::beginTransaction();

            $profile->update($request->only([
                'business_name',
                'description',
                'phone',
                'category',
                'address',
                'city',
                'state',
                'zip_code',
                'latitude',
                'longitude',
            ]));

            if ($request->hasFile('logo')) {
                $oldLogo = $profile->images()->where('is_logo', true)->first();

                if ($oldLogo) {
                    \App\Services\FileUploadService::delete($oldLogo->image_path, 'public');
                    $oldLogo->delete();
                }

                $path = \App\Services\FileUploadService::upload($request->file('logo'), 'business-logos', 'public');

                $profile->update(['logo_path' => $path]);
                $profile->images()->create(['image_path' => $path, 'is_logo' => true]);
            }

            if ($request->delete_image_ids) {
                $imagesToDelete = BusinessImage::whereIn('id', $request->delete_image_ids)
                    ->where('business_profile_id', $profile->id)
                    ->get();

                foreach ($imagesToDelete as $img) {
                    \App\Services\FileUploadService::delete($img->image_path, 'public');
                    $img->delete();
                }
            }

            foreach ($request->file('new_images', []) as $image) {
                $path = \App\Services\FileUploadService::upload($image, 'business-images', 'public');
                $profile->images()->create(['image_path' => $path, 'is_logo' => false]);
            }

            DB::commit();

            return back()->with('success-toast', 'Business settings updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error updating business general settings: {$e->getMessage()}");

            return back()->with('error-toast', 'Error updating business settings. Please try again.');
        }
    }

    public function updateAdvancedSettings(Request $request)
    {
        $profile = $this->managedBusinessProfile();

        $request->validate([
            'settings' => 'nullable|array',
        ]);

        try {
            if (! $profile) {
                return back()->with('error-toast', 'Business profile not found.');
            }

            $profile->update([
                'settings' => \App\Support\ProviderSettings::sanitize(array_merge($profile->settings ?? [], $request->settings ?? [])),
                'has_setup_business_policy' => true,
            ]);

            return back()->with('success-toast', 'Advanced business settings updated successfully.');
        } catch (\Exception $e) {
            Log::error("Error updating business advanced settings: {$e->getMessage()}");

            return back()->with('error-toast', 'Error updating advanced settings. Please try again.');
        }
    }

    public function markFavourites(Request $request)
    {
        try {
            $request->validate(['id' => 'required|exists:business_profiles,id']);

            $existing = FavouriteBusiness::query()->where('user_id', auth()->id())->where('business_profile_id', $request->id)->first();
            $message = '';
            if (! $existing) {
                FavouriteBusiness::query()->create(
                    [
                        'user_id' => auth()->id(),
                        'business_profile_id' => $request->id,
                    ]
                );
                $message = 'Business marked as favourite.';
            } else {
                $existing->delete();
                $message = 'Business removed from favourites.';
            }

            return back()->with('success-toast', $message);

        } catch (\Exception $e) {
            Log::error("Error marking business as favourite: {$e->getMessage()}");

            return back()->with('error-toast', 'Error marking business as favourite. Please try again.');
        }
    }

    public function getUserFav()
    {
        $favourites = FavouriteBusiness::query()->where('user_id', auth()->id())
            ->with(['businessProfile.user', 'user'])
            ->get();

        return response()->json($favourites);
    }
}
