<?php

namespace App\Http\Controllers\Provider\Onboarding;

use App\Enum\UserRoleEnum;
use App\Http\Controllers\Controller;
use App\Jobs\SaveWorkHourJob;
use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\ProviderServiceCategory;
use App\Models\Service;
use App\Models\TeamMember;
use App\Models\WorkHour;
use App\Notifications\BusinessSetupCompleteNotification;
use App\Services\ProviderLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class OnboardingController extends Controller
{
    public function index()
    {
        $user = auth_user();
        $profile = $user->businessProfile;
        $hasService = Service::where('provider_id', $user->id)->exists();

        if ($profile && $profile->has_onboarded) {
            return to_route('business.dashboard');
        }

        // Determine current step based on what's missing
        if (! $profile) {
            return redirect()->route('onboarding.business-profile');
        }

        // 2. Work Hours (check if any exist)
        if (! WorkHour::where('provider_id', $user->id)->exists()) {
            return redirect()->route('onboarding.work-hours');
        }

        // 3. Services (check if any exist)
        if (! $hasService) {
            return redirect()->route('onboarding.services');
        }

        // If they have services but aren't marked onboarded, send them to finish (which sets the flag)
        return redirect()->route('onboarding.services');
    }

    public function businessProfile()
    {
        $user = auth_user();
        $categories = Category::orderBy('name')->get()->map(function ($category) {
            return [
                'value' => $category->slug,
                'label' => $category->name,
            ];
        });

        return Inertia::render('provider/onboarding/business-profile', [
            'step' => 'profile',
            'categories' => $categories,
            'businessProfile' => $user->businessProfile ? [
                'business_name' => $user->businessProfile->business_name,
                'description' => $user->businessProfile->description,
                'address' => $user->businessProfile->address,
                'city' => $user->businessProfile->city,
                'state' => $user->businessProfile->state,
                'zip_code' => $user->businessProfile->zip_code,
                'phone' => $user->businessProfile->phone,
                'category' => $user->businessProfile->category,
                'latitude' => $user->businessProfile->latitude,
                'longitude' => $user->businessProfile->longitude,
                'images' => $user->businessProfile->images->map(function ($img) {
                    return [
                        'id' => $img->id,
                        'image_path' => \Illuminate\Support\Facades\Storage::url($img->image_path),
                        'is_logo' => $img->is_logo,
                    ];
                }),
            ] : null,
        ]);
    }

    public function storeBusinessProfile(Request $request)
    {
        $user = auth_user();
        $hasProfile = $user->businessProfile()->exists();

        $request->validate([
            'business_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'images' => $hasProfile ? 'nullable|array|max:3' : 'required|array|min:1|max:3',
            'images.*' => 'image|max:5120',
            'cover_index' => [
                'nullable',
                'integer',
                'min:0',
                'max:2',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    $imagesCount = is_array($request->images) ? count($request->images) : 0;
                    if ($imagesCount > 0 && (int) $value >= $imagesCount) {
                        $fail('Invalid cover photo selection.');
                    }
                },
            ],
            'address' => 'required|string|max:500',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'zip_code' => 'nullable|string|max:20',
            'phone' => 'nullable|string|max:20',
            'category' => 'required|string|exists:categories,slug',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ]);

        try {
            DB::beginTransaction();
            $user = auth_user();

            $data = [
                'user_id' => $user->id,
                'business_name' => $request->business_name,
                'slug' => Str::slug($request->business_name).'-'.Str::random(6),
                'description' => $request->description,
                'address' => $request->address,
                'city' => $request->city,
                'state' => $request->state,
                'zip_code' => $request->zip_code,
                'phone' => $request->phone,
                'category' => $request->category,
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
            ];

            $businessProfile = BusinessProfile::updateOrCreate(
                ['user_id' => $user->id],
                $data
            );

            // Handle images upload (listing banners — profile logo is set later in business settings)
            if ($request->hasFile('images')) {
                $businessProfile->images()->delete();

                $files = array_values($request->file('images'));
                $coverIndex = min(
                    max((int) $request->input('cover_index', 0), 0),
                    max(count($files) - 1, 0),
                );

                if ($coverIndex > 0 && count($files) > 1) {
                    $files = array_merge(
                        array_slice($files, $coverIndex),
                        array_slice($files, 0, $coverIndex),
                    );
                }

                foreach ($files as $image) {
                    $path = \App\Services\FileUploadService::upload(
                        $image,
                        'business-images',
                        'public'
                    );
                    $businessProfile->images()->create([
                        'image_path' => $path,
                        'is_logo' => false,
                    ]);
                }
            }

            $this->ensureProviderTeamMember($user);

            DB::commit();

            return redirect()->route('onboarding.work-hours');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error creating business profile: {$e->getMessage()}");

            return back()->withErrors(['business_name' => 'Error creating business profile. Please try again.']);
        }
    }

    public function workHours()
    {
        $user = auth_user();
        if (! $user->businessProfile) {
            return to_route('onboarding.business-profile')
                ->with('error-toast', 'Please create your business profile before setting work hours.');
        }

        if ($user->businessProfile->has_onboarded) {
            return to_route('business.dashboard')->with('error-toast', 'You already have a business profile.');
        }

        $existingHours = WorkHour::where('provider_id', $user->id)->get();
        $schedule = null;

        if ($existingHours->count() > 0) {
            $schedule = [];
            foreach ($existingHours as $hour) {
                $schedule[$hour->day_of_week] = [
                    'isOpen' => ! $hour->is_closed,
                    'shifts' => [
                        [
                            'start' => $hour->start_time ? substr($hour->start_time, 0, 5) : '09:00',
                            'end' => $hour->end_time ? substr($hour->end_time, 0, 5) : '17:00',
                            'breaks' => $hour->breaks ?: [],
                        ],
                    ],
                ];
            }
        }

        return Inertia::render('provider/onboarding/work-hours', [
            'step' => 'hours',
            'schedule' => $schedule,
        ]);
    }

    public function storeWorkHours(Request $request)
    {
        $validated = $request->validate([
            'schedule' => 'required|array',
            'schedule.*.isOpen' => 'required|boolean',
            'schedule.*.shifts' => 'required|array',
            'schedule.*.shifts.*.start' => 'required|string',
            'schedule.*.shifts.*.end' => 'required|string',
            'schedule.*.shifts.*.breaks' => 'nullable|array',
            'schedule.*.shifts.*.breaks.*.start' => 'required|string',
            'schedule.*.shifts.*.breaks.*.end' => 'required|string',
        ]);
        $user = auth_user();

        // Additional sanity checks (avoid invalid times silently saving).
        foreach ($validated['schedule'] as $day => $dayData) {
            if (! ($dayData['isOpen'] ?? false)) {
                continue;
            }

            $shift = $dayData['shifts'][0] ?? null;
            if (! $shift) {
                return back()->withErrors([
                    "schedule.$day.shifts" => 'Please add a shift for this day.',
                ]);
            }

            $start = (string) ($shift['start'] ?? '');
            $end = (string) ($shift['end'] ?? '');

            if ($start === '' || $end === '' || $start >= $end) {
                return back()->withErrors([
                    "schedule.$day.shifts.0.start" => 'Start time must be before end time.',
                ]);
            }

            foreach (($shift['breaks'] ?? []) as $breakIndex => $break) {
                $bStart = (string) ($break['start'] ?? '');
                $bEnd = (string) ($break['end'] ?? '');
                if ($bStart === '' || $bEnd === '' || $bStart >= $bEnd) {
                    return back()->withErrors([
                        "schedule.$day.shifts.0.breaks.$breakIndex.start" => 'Break start must be before break end.',
                    ]);
                }
                if ($bStart < $start || $bEnd > $end) {
                    return back()->withErrors([
                        "schedule.$day.shifts.0.breaks.$breakIndex.start" => 'Break must be within the shift time.',
                    ]);
                }
            }
        }

        try {
            SaveWorkHourJob::dispatch($validated['schedule'], $user);
        } catch (\Throwable $e) {
            Log::error('Error saving work hours', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error-toast', 'Could not save your work hours. Please try again.');
        }

        return redirect()->route('onboarding.services')->with('success-toast', 'Work hours saved.');
    }

    public function services()
    {

        $user = auth_user();

        if (! $user->businessProfile) {
            return to_route('onboarding.business-profile')
                ->with('error-toast', 'Please create your business profile before adding services.');
        }

        if ($user->businessProfile->has_onboarded) {
            return to_route('business.dashboard')->with('error-toast', 'You already have a business profile.');
        }

        $businessCategory = null;
        if ($user->businessProfile?->category) {
            $cat = Category::where('slug', $user->businessProfile->category)->select(['id', 'name'])->first();
            if ($cat) {
                $businessCategory = [
                    'id' => $cat->id,
                    'name' => $cat->name,
                ];
            }
        }

        $existingServices = Service::where('provider_id', $user->id)->get();
        $serviceCategories = $user->serviceCategories()->get()->map(function ($category) {
            return [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ];
        });

        return Inertia::render('provider/onboarding/services', [
            'step' => 'services',
            'businessCategory' => $businessCategory,
            'serviceCategories' => $serviceCategories,
            'services' => $existingServices->map(function ($service) {
                return [
                    'id' => $service->id,
                    'name' => $service->name,
                    'description' => $service->description,
                    'price' => $service->price,
                    'duration_minutes' => $service->duration_minutes,
                    'service_category_id' => $service->service_category_id,
                ];
            }),
        ]);
    }

    public function storeServices(Request $request)
    {
        $request->validate([
            'service_category_id' => [
                'required',
                Rule::exists('provider_service_categories', 'id')->where(
                    fn ($query) => $query->where('provider_id', auth_user()->id)
                ),
            ],
            'name' => 'required|string|max:255',
            'price' => 'required|numeric',
            'duration_minutes' => 'required|integer',
            'description' => 'nullable|string',
        ],
            [
                'service_category_id.required' => 'Please select a service category.',
                'service_category_id.exists' => 'Please select a valid service category.',
                'name.required' => 'Please enter a service name.',
                'name.string' => 'Please enter a valid service name.',
                'name.max' => 'Please enter a service name less than 255 characters.',
                'price.required' => 'Please enter a service price.',
                'price.numeric' => 'Please enter a valid service price.',
            ]);

        $user = auth_user();
        $categoryId = null;
        if ($user->businessProfile?->category) {
            $categoryId = Category::where('slug', $user->businessProfile->category)->value('id');
        }
        if (! $categoryId) {
            return back()->withErrors([
                'category_id' => 'Please select a valid business category in your business profile first.',
            ]);
        }

        Service::create([
            'provider_id' => $user->id,
            'category_id' => $categoryId,
            'service_category_id' => $request->service_category_id,
            'name' => $request->name,
            'description' => $request->description,
            'duration_minutes' => $request->duration_minutes,
            'price' => $request->price,
            'status' => 'active',
        ]);

        $this->ensureProviderTeamMember($user);

        // Mark as onboarded and update role
        $user->businessProfile->update(['has_onboarded' => true]);
        $user->update(['role' => \App\Enum\UserRoleEnum::PROVIDER->value]);

        $user->notify(new BusinessSetupCompleteNotification);

        return redirect()->route('onboarding.success');

    }

    public function storeServiceCategory(Request $request)
    {
        $user = auth_user();

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('provider_service_categories', 'name')->where(
                    fn ($query) => $query->where('provider_id', $user->id)
                ),
            ],
        ]);

        ProviderServiceCategory::create([
            'provider_id' => $user->id,
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(5)),
        ]);

        return back()->with('success-toast', 'Service category added.');
    }

    public function success()
    {
        $user = auth_user();

        return Inertia::render('provider/onboarding/success', [
            'is_verified' => $user->is_verified ?? false,
        ]);
    }

    public function verification()
    {
        $user = auth_user();
        $existingVerification = \App\Models\ProviderVerification::where('user_id', $user->id)
            ->latest()
            ->first();

        return Inertia::render('provider/onboarding/verification', [
            'step' => 'verification',
            'existingVerification' => $existingVerification ? [
                'status' => $existingVerification->status,
                'document_type' => $existingVerification->document_type,
                'rejection_reason' => $existingVerification->rejection_reason,
                'created_at' => $existingVerification->created_at,
            ] : null,
            'is_verified' => (bool) $user->is_verified,
        ]);
    }

    public function storeVerification(Request $request)
    {
        $user = auth_user();

        // Check if already verified
        if ($user->is_verified) {
            return redirect()->route('onboarding.index');
        }

        // Check for pending verification
        $existingPending = \App\Models\ProviderVerification::where('user_id', $user->id)
            ->where('status', 'pending')
            ->first();

        if ($existingPending) {
            return back()->withErrors(['document' => 'You already have a pending verification request.']);
        }

        $validated = $request->validate([
            'document_type' => 'required|in:voters_card,utility_bill,bank_statement,drivers_license,national_id,passport,cac_registration,tax_certificate,business_license',
            'document' => 'required|file|mimes:jpg,jpeg,png,pdf|max:10240',
        ], [
            'document.max' => 'This file is over 10MB. Take a new photo or upload a smaller PDF.',
            'document.uploaded' => 'This file is too large to upload. Try a photo or a PDF under 10MB.',
            'document.mimes' => 'Upload a JPG, PNG or PDF.',
        ]);

        // Store document securely using FileUploadService
        $path = \App\Services\FileUploadService::upload(
            $request->file('document'),
            'verifications',
            'private'
        );

        \App\Models\ProviderVerification::create([
            'user_id' => $user->id,
            'document_type' => $validated['document_type'],
            'document_path' => $path,
            'status' => 'pending',
        ]);

        // Ensure they are marked as onboarded
        $user->businessProfile->update(['has_onboarded' => true]);
        $user->update(['role' => \App\Enum\UserRoleEnum::PROVIDER->value]);

        return redirect()->route('business.dashboard')->with('success-toast', 'Verification request submitted successfully! We will review it shortly.');
    }

    public function skip(string $stage)
    {

        if (! in_array($stage, ['work-hours', 'services'])) {
            return redirect()->route('onboarding.index')->with('error', 'Invalid onboarding stage.');
        }

        $user = auth_user();

        if ($stage === 'work-hours') {
            $defaultDays = days();
            SaveWorkHourJob::dispatch($defaultDays, $user);

            return redirect()->route('onboarding.services');
        }

        ProviderLogService::log($user->id, 'Finish setting up business profile', 'Just finish setting up business profile');

        $user->businessProfile->update(['has_onboarded' => true]);
        $user->update(['role' => UserRoleEnum::PROVIDER->value]);
        $this->ensureProviderTeamMember($user);

        $user->notify(new BusinessSetupCompleteNotification);

        return redirect()->route('onboarding.success');

    }

    private function ensureProviderTeamMember($user): void
    {
        TeamMember::firstOrCreate(
            [
                'provider_id' => $user->id,
                'user_id' => $user->id,
            ],
            [
                'role' => 'admin',
                'is_active' => true,
                'invited_by' => $user->id,
                'invited_at' => now(),
                'accepted_at' => now(),
            ],
        );
    }
}
