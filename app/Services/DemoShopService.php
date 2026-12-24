<?php

namespace App\Services;

use App\Enum\UserRoleEnum;
use App\Models\Appointment;
use App\Models\BookingMessage;
use App\Models\BookingWaitlistEntry;
use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\PromoCode;
use App\Models\ProviderServiceCategory;
use App\Models\Review;
use App\Models\Service;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\WorkHour;
use App\Support\ProviderSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds the demo shop shown to businesses we want to onboard. Every reset wipes the shop's
 * bookings and settings and rebuilds them around today. The logo and gallery are kept.
 */
class DemoShopService
{
    public const OWNER_EMAIL = 'demo.shop@proxideck.test';

    public const CLIENT_EMAIL = 'demo.client@proxideck.test';

    public const SLUG = 'glow-house-demo';

    private const HISTORY_DAYS = 75;

    private const UPCOMING_DAYS = 10;

    private const CLIENT_NAMES = [
        'Amaka Obi', 'Zainab Bello', 'Funke Adeyemi', 'Chioma Eze', 'Halima Musa', 'Bisi Lawal',
        'Ngozi Okafor', 'Temi Bankole', 'Ruth Danladi', 'Ese Oghene', 'Kemi Salako', 'Ifeoma Nwosu',
    ];

    /**
     * Name, group, category slug, minutes, price, starting price, description.
     */
    private const SERVICES = [
        ['Knotless braids', 'Hair', 'salon', 240, 25000, true, 'Light, neat braids. Price depends on length and size.'],
        ['Silk press', 'Hair', 'salon', 90, 15000, false, 'Wash, treatment and a smooth, shiny press.'],
        ['Wash and blow dry', 'Hair', 'salon', 60, 7000, false, 'Shampoo, conditioner and blow dry.'],
        ['Cornrows', 'Hair', 'salon', 120, 8000, true, 'Simple or styled cornrows.'],
        ['Gel manicure', 'Nails', 'nails', 60, 9000, false, 'Shape, cuticle care and gel polish.'],
        ['Classic pedicure', 'Nails', 'nails', 60, 10000, false, 'Soak, scrub, shape and polish.'],
        ['Event makeup', 'Makeup', 'makeup', 90, 30000, true, 'Full glam for parties and owambe.'],
    ];

    /**
     * Visits on a normal day: person, start time, service. Nobody is booked twice at once.
     */
    private const DAY_PLANS = [
        [
            ['owner', '10:00', 'Silk press'], ['hair', '11:00', 'Knotless braids'], ['nails', '13:00', 'Gel manicure'],
            ['owner', '15:00', 'Event makeup'], ['nails', '16:00', 'Classic pedicure'],
        ],
        [
            ['hair', '10:00', 'Wash and blow dry'], ['nails', '11:00', 'Classic pedicure'], ['owner', '12:00', 'Silk press'],
            ['hair', '14:00', 'Cornrows'],
        ],
        [
            ['owner', '09:30', 'Event makeup'], ['hair', '12:00', 'Knotless braids'], ['nails', '14:00', 'Gel manicure'],
        ],
    ];

    private const SUNDAY_PLAN = [
        ['owner', '13:00', 'Silk press'], ['nails', '15:00', 'Gel manicure'],
    ];

    private const REVIEWS = [
        [5, 'My hair came out so neat. I was in and out on time.'],
        [5, 'Booked at night, got confirmed in the morning. No back and forth.'],
        [4, 'Lovely work. The shop was a bit busy but worth it.'],
        [5, 'They are gentle and very friendly. I will be back.'],
        [5, 'Exactly the style I showed them.'],
        [4, 'Good service and the price was what I saw online.'],
        [5, 'I got so many compliments. Thank you!'],
    ];

    public function exists(): bool
    {
        return BusinessProfile::query()
            ->where('is_demo', true)
            ->whereRelation('user', 'email', self::OWNER_EMAIL)
            ->exists();
    }

    public function reset(?string $password = null): BusinessProfile
    {
        return DB::transaction(function () use ($password): BusinessProfile {
            $owner = $this->account(self::OWNER_EMAIL, 'Sade Williams', UserRoleEnum::PROVIDER, $password);
            $client = $this->account(self::CLIENT_EMAIL, 'Tolu Adebayo', UserRoleEnum::CLIENT, $password);

            $this->wipe($owner, $client);

            $profile = $this->profile($owner);
            $services = $this->services($owner);
            $this->workHours($owner);
            $staff = $this->team($owner);

            PromoCode::create([
                'provider_id' => $owner->id,
                'code' => 'WELCOME10',
                'discount_type' => PromoCode::TYPE_PERCENT,
                'discount_value' => 10,
                'is_active' => true,
            ]);

            $this->bookings($owner, $services, $staff);
            $this->clientStory($owner, $client, $services, $staff);

            return $profile;
        });
    }

    /**
     * Without a password, an existing account keeps its own and a new one gets a random one nobody knows.
     */
    private function account(string $email, string $name, UserRoleEnum $role, ?string $password = null): User
    {
        $user = User::firstWhere('email', $email) ?? new User;

        $user->forceFill([
            'email' => $email,
            'name' => $name,
            'role' => $role,
            'is_verified' => $role === UserRoleEnum::PROVIDER,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        if ($password || ! $user->exists) {
            $user->password = $password ?: Str::random(40);
        }

        // Existing accounts are saved quietly so a reset never sends a welcome message.
        $user->exists ? $user->saveQuietly() : $user->save();

        return $user;
    }

    private function wipe(User $owner, User $client): void
    {
        foreach ([Appointment::class, PromoCode::class, BookingWaitlistEntry::class, WorkHour::class, TeamMember::class] as $model) {
            $model::query()->where('provider_id', $owner->id)->delete();
        }

        Service::withTrashed()->where('provider_id', $owner->id)->forceDelete();
        ProviderServiceCategory::query()->where('provider_id', $owner->id)->delete();

        $owner->notifications()->delete();
        $client->notifications()->delete();
    }

    private function profile(User $owner): BusinessProfile
    {
        $profile = BusinessProfile::firstOrNew(['user_id' => $owner->id]);

        $profile->forceFill([
            'is_demo' => true,
            'business_name' => 'Glow House (Demo)',
            'slug' => self::SLUG,
            'description' => 'Hair, nails and makeup in one place. This is a demo shop that shows how Proxideck works, so its bookings and reviews are samples.',
            'address' => '12 Admiralty Way, Lekki Phase 1',
            'city' => 'Lekki',
            'state' => 'Lagos',
            'phone' => '08000000000',
            'category' => 'salon',
            'latitude' => 6.4474,
            'longitude' => 3.4723,
            'has_onboarded' => true,
            'has_setup_business_policy' => true,
            'trial_ends_at' => now()->addDays(30),
            'trial_reminder_sent_at' => null,
            'settings' => ProviderSettings::resolve([
                'allowSameDay' => true,
                'accept_online_payment' => false,
                'accept_offline_booking' => true,
            ]),
        ])->save();

        return $profile;
    }

    /**
     * @return Collection<string, Service>
     */
    private function services(User $owner): Collection
    {
        $categoryIds = Category::query()->pluck('id', 'slug');

        return collect(self::SERVICES)->mapWithKeys(function (array $row) use ($owner, $categoryIds): array {
            [$name, $group, $categorySlug, $minutes, $price, $isStarting, $description] = $row;

            $serviceCategory = ProviderServiceCategory::firstOrCreate(
                ['provider_id' => $owner->id, 'slug' => Str::slug($group)],
                ['name' => $group],
            );

            return [$name => Service::create([
                'provider_id' => $owner->id,
                'category_id' => $categoryIds[$categorySlug] ?? null,
                'service_category_id' => $serviceCategory->id,
                'name' => $name,
                'description' => $description,
                'duration_minutes' => $minutes,
                'buffer_time_minutes' => 0,
                'price' => $price,
                'price_is_starting' => $isStarting,
                'status' => 'active',
            ])];
        });
    }

    private function workHours(User $owner): void
    {
        foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day) {
            WorkHour::create([
                'provider_id' => $owner->id,
                'day_of_week' => $day,
                'start_time' => $day === 'Sunday' ? '12:00' : '09:00',
                'end_time' => $day === 'Sunday' ? '18:00' : '19:00',
                'breaks' => [],
                'is_closed' => false,
            ]);
        }
    }

    /**
     * @return array{owner: null, hair: TeamMember, nails: TeamMember} Visits without a team member belong to the owner
     */
    private function team(User $owner): array
    {
        $join = fn (User $user, string $role): TeamMember => TeamMember::create([
            'provider_id' => $owner->id,
            'user_id' => $user->id,
            'role' => $role,
            'is_active' => true,
            'invited_by' => $owner->id,
            'invited_at' => now(),
            'accepted_at' => now(),
        ]);

        $join($owner, 'admin');

        return [
            'owner' => null,
            'hair' => $join($this->account('demo.staff1@proxideck.test', 'Blessing Udo', UserRoleEnum::PROVIDER), 'staff'),
            'nails' => $join($this->account('demo.staff2@proxideck.test', 'Mariam Sani', UserRoleEnum::PROVIDER), 'staff'),
        ];
    }

    /**
     * @param  Collection<string, Service>  $services
     * @param  array<string, TeamMember|null>  $staff
     */
    private function bookings(User $owner, Collection $services, array $staff): void
    {
        $clients = collect(self::CLIENT_NAMES)->map(
            fn (string $name, int $index): User => $this->account('demo.client'.($index + 1).'@proxideck.test', $name, UserRoleEnum::CLIENT),
        );
        $today = CarbonImmutable::today();
        $visitCount = 0;
        $completedCount = 0;

        foreach (range(-self::HISTORY_DAYS, self::UPCOMING_DAYS) as $offset) {
            $day = $today->addDays($offset);
            $plan = $day->isSunday() ? self::SUNDAY_PLAN : self::DAY_PLANS[$day->dayOfYear % count(self::DAY_PLANS)];

            // The shop was quieter a while ago, and upcoming days still have room to book.
            if ($offset < -30 || $offset > 0) {
                $plan = array_slice($plan, 0, 2);
            }

            // Half of the clients only found the shop in the last few weeks.
            $knownClients = $offset < -25 ? intdiv($clients->count(), 2) : $clients->count();

            foreach ($plan as [$person, $time, $serviceName]) {
                $visitCount++;
                $service = $services[$serviceName];
                $start = $day->setTimeFromTimeString($time);
                $isOver = $start->addMinutes($service->duration_minutes)->isPast();
                $status = match (true) {
                    $isOver && $offset < 0 && $visitCount % 13 === 0 => 'cancelled',
                    $isOver => 'completed',
                    default => 'confirmed',
                };

                $appointment = $this->book($owner, $clients[$visitCount * 5 % $knownClients], $service, $staff[$person], $start, $status);

                if ($status === 'completed' && $offset < 0 && ++$completedCount % 3 === 0) {
                    $this->review($appointment, ...self::REVIEWS[$completedCount / 3 % count(self::REVIEWS)]);
                }
            }
        }

        // New requests waiting for the shop to accept them.
        $this->book($owner, $clients[3], $services['Gel manicure'], $staff['nails'], $today->addDays(2)->setTime(17, 0), 'pending');
        $this->book($owner, $clients[8], $services['Silk press'], $staff['owner'], $today->addDays(3)->setTime(16, 0), 'pending');
    }

    /**
     * What the demo client sees: a request to accept, a confirmed visit with a chat, and a past visit to review.
     *
     * @param  Collection<string, Service>  $services
     * @param  array<string, TeamMember|null>  $staff
     */
    private function clientStory(User $owner, User $client, Collection $services, array $staff): void
    {
        $today = CarbonImmutable::today();

        $this->book($owner, $client, $services['Classic pedicure'], $staff['nails'], $today->subDays(12)->setTime(17, 0), 'completed');
        $this->book($owner, $client, $services['Gel manicure'], $staff['nails'], $today->addDay()->setTime(17, 0), 'pending');
        $confirmed = $this->book($owner, $client, $services['Cornrows'], $staff['hair'], $today->addDays(4)->setTime(16, 0), 'confirmed');

        foreach ([
            [$client, 'Hi! Should I come with my own extensions?'],
            [$owner, 'Hello Tolu, no need. We have black and brown here.'],
            [$client, 'Perfect, black please. See you then!'],
        ] as $index => [$sender, $body]) {
            (new BookingMessage)->forceFill([
                'appointment_id' => $confirmed->id,
                'user_id' => $sender->id,
                'body' => $body,
                'created_at' => now()->subHours(5)->addMinutes($index * 9),
            ])->save();
        }
    }

    private function book(User $owner, User $client, Service $service, ?TeamMember $member, CarbonImmutable $start, string $status): Appointment
    {
        $end = $start->addMinutes($service->duration_minutes);
        $isCompleted = $status === 'completed';
        $isAccepted = $isCompleted || $status === 'confirmed';

        $appointment = new Appointment([
            'provider_id' => $owner->id,
            'client_id' => $client->id,
            'service_id' => $service->id,
            'team_member_id' => $member?->id,
            'start_time' => $start,
            'end_time' => $end,
            'buffer_time_minutes' => 0,
            'status' => $status,
            'price' => $service->price,
            'payment_method' => 'offline',
            'client_name' => $client->name,
            'client_email' => $client->email,
            'client_approved' => $isCompleted,
            'client_approved_at' => $isCompleted ? $end : null,
            'provider_approved' => $isAccepted,
            'provider_approved_at' => $isAccepted ? $start->subDays(2) : null,
            'cancelled_by' => $status === 'cancelled' ? 'client' : null,
            'cancellation_reason' => $status === 'cancelled' ? 'Something came up.' : null,
        ]);
        $appointment->created_at = $start->subDays(3)->min(CarbonImmutable::now()->subHours(6));
        $appointment->save();
        $appointment->services()->attach($service->id, ['team_member_id' => $member?->id]);

        return $appointment;
    }

    private function review(Appointment $appointment, int $rating, string $comment): void
    {
        $review = new Review([
            'appointment_id' => $appointment->id,
            'user_id' => $appointment->client_id,
            'provider_id' => $appointment->provider_id,
            'rating' => $rating,
            'comment' => $comment,
        ]);
        $review->created_at = $appointment->end_time->copy()->addHours(3)->min(now());
        $review->save();
    }
}
