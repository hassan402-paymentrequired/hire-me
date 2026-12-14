<?php

namespace App\Http\Controllers\Provider\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ProviderVerification;
use App\Models\Review;
use App\Models\User;
use App\Models\WalletTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Visits that happened and were paid for at the visit.
     *
     * @var list<string>
     */
    private const EARNED_STATUSES = ['completed', 'pending_completion'];

    /**
     * Visits that are still coming up.
     *
     * @var list<string>
     */
    private const BOOKED_STATUSES = ['pending', 'confirmed'];

    public function dashboard(): Response|RedirectResponse
    {
        $user = auth_user();

        if (! $user->hasProviderSetup()) {
            return redirect()->route('onboarding.index')->with('error-toast', 'Please complete your provider profile before continuing.');
        }

        $now = CarbonImmutable::now();
        $existingVerification = ProviderVerification::where('user_id', $user->id)->latest()->first();
        $businessSlug = $user->businessProfile?->slug;

        return Inertia::render('provider/dashboard/index', [
            'stats' => $this->stats($user, $now),
            'upcomingAppointments' => $this->upcomingAppointments($user, $now),
            'needsAttention' => $this->needsAttention($user, $now, $existingVerification),
            'is_verified' => $user->is_verified,
            'verification_status' => $existingVerification ? [
                'status' => $existingVerification->status,
                'rejection_reason' => $existingVerification->rejection_reason,
                'created_at' => $existingVerification->created_at,
            ] : null,
            'revenueThisWeek' => $this->revenueThisWeek($user, $now),
            'today' => $this->today($user, $now),
            'booking_url' => $businessSlug ? route('provider.show', $businessSlug) : null,
        ]);
    }

    /**
     * Month-to-date figures, compared with the same stretch of last month.
     *
     * @return array<string, array{value: float|int, change: float|null}>
     */
    private function stats(User $user, CarbonImmutable $now): array
    {
        $current = [$now->startOfMonth(), $now];
        $previousStart = $now->subMonthNoOverflow()->startOfMonth();
        $previous = [$previousStart, $previousStart->add($now->startOfMonth()->diff($now))->min($previousStart->endOfMonth())];

        $earned = fn (array $range): float => (float) $user->appointmentsAsProvider()
            ->whereIn('status', self::EARNED_STATUSES)
            ->whereBetween('start_time', $range)
            ->sum('price');

        $bookings = fn (array $range): int => $user->appointmentsAsProvider()
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', $range)
            ->count();

        $firstBookings = $this->firstBookingDates($user);
        $newClients = fn (array $range): int => $firstBookings
            ->filter(fn (CarbonImmutable $firstBookedAt) => $firstBookedAt->between(...$range))
            ->count();

        $revenue = [$earned($current), $earned($previous)];
        $bookingCounts = [$bookings($current), $bookings($previous)];
        $clientCounts = [$newClients($current), $newClients($previous)];

        $overallRating = (float) Review::where('provider_id', $user->id)->avg('rating');
        $ratingBeforeThisMonth = Review::where('provider_id', $user->id)
            ->where('created_at', '<', $now->startOfMonth())
            ->avg('rating');

        return [
            'revenue' => ['value' => $revenue[0], 'change' => $this->percentChange(...$revenue)],
            'bookings' => ['value' => $bookingCounts[0], 'change' => $this->percentChange(...$bookingCounts)],
            'new_clients' => ['value' => $clientCounts[0], 'change' => $this->percentChange(...$clientCounts)],
            'rating' => [
                'value' => round($overallRating, 1),
                'change' => $ratingBeforeThisMonth === null ? null : round($overallRating - (float) $ratingBeforeThisMonth, 1),
            ],
        ];
    }

    private function percentChange(float|int $current, float|int $previous): ?float
    {
        if ($previous <= 0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    /**
     * When each client first booked this provider, keyed by account or email.
     *
     * @return Collection<int, CarbonImmutable>
     */
    private function firstBookingDates(User $user): Collection
    {
        return $user->appointmentsAsProvider()
            ->where('status', '!=', 'cancelled')
            ->where(fn (Builder $query) => $query->whereNotNull('client_id')->orWhereNotNull('client_email'))
            ->groupBy(DB::raw('COALESCE(client_id, LOWER(client_email))'))
            ->selectRaw('MIN(created_at) as first_booked_at')
            ->pluck('first_booked_at')
            ->map(fn (string $date) => CarbonImmutable::parse($date));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function upcomingAppointments(User $user, CarbonImmutable $now): Collection
    {
        return $user->appointmentsAsProvider()
            ->with(['service', 'services', 'client'])
            ->whereIn('status', self::BOOKED_STATUSES)
            ->where('start_time', '>=', $now)
            ->orderBy('start_time')
            ->take(5)
            ->get()
            ->map(fn (Appointment $appointment): array => [
                'id' => $appointment->id,
                'client' => $appointment->client?->name ?? $appointment->client_name ?? 'Guest client',
                'service' => $appointment->services->pluck('name')->filter()->join(', ')
                    ?: ($appointment->service?->name ?? 'Service'),
                'time' => $appointment->start_time->format('g:i A'),
                'date' => match (true) {
                    $appointment->start_time->isToday() => 'Today',
                    $appointment->start_time->isTomorrow() => 'Tomorrow',
                    default => $appointment->start_time->format('D, j M'),
                },
                'status' => $appointment->status,
                'href' => route('schedule.appointments.index', ['appointment' => $appointment->id], false),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function needsAttention(User $user, CarbonImmutable $now, ?ProviderVerification $verification): Collection
    {
        $pending = fn () => $user->appointmentsAsProvider()->where('status', 'pending');

        $urgentBookingsCount = $pending()->whereBetween('start_time', [$now, $now->addHours(3)])->count();
        $awaitingConfirmationCount = $pending()->where('start_time', '>', $now->addHours(3))->count();

        $pendingClientConfirmationCount = $user->appointmentsAsProvider()
            ->where('status', 'pending_completion')
            ->where('provider_approved', true)
            ->where(fn (Builder $query) => $query->whereNull('client_approved')->orWhere('client_approved', false))
            ->count();

        $payoutIssueCount = config('features.online_payments')
            ? WalletTransaction::where('user_id', $user->id)
                ->where('type', WalletTransaction::TYPE_WITHDRAWAL)
                ->where(fn (Builder $query) => $query
                    ->where('status', WalletTransaction::STATUS_FAILED)
                    ->orWhere(fn (Builder $query) => $query
                        ->where('status', WalletTransaction::STATUS_PENDING)
                        ->where('created_at', '<=', $now->subDay())))
                ->count()
            : 0;

        $isRejected = $verification?->status === 'rejected';
        $appointmentsUrl = fn (string $status) => route('schedule.appointments.index', ['status' => $status], false);

        return collect([
            $urgentBookingsCount > 0 ? [
                'type' => 'urgent_bookings',
                'count' => $urgentBookingsCount,
                'label' => 'Urgent bookings',
                'description' => 'Pending appointments starting within the next 3 hours.',
                'href' => $appointmentsUrl('pending'),
                'action_label' => 'Review now',
                'tone' => 'danger',
            ] : null,
            $awaitingConfirmationCount > 0 ? [
                'type' => 'awaiting_confirmation',
                'count' => $awaitingConfirmationCount,
                'label' => 'Awaiting confirmation',
                'description' => 'Bookings are waiting for you to confirm or decline.',
                'href' => $appointmentsUrl('pending'),
                'action_label' => 'Open bookings',
                'tone' => 'warning',
            ] : null,
            $pendingClientConfirmationCount > 0 ? [
                'type' => 'pending_client_confirmation',
                'count' => $pendingClientConfirmationCount,
                'label' => 'Pending client confirmations',
                'description' => 'Completed appointments still need client confirmation.',
                'href' => $appointmentsUrl('pending_completion'),
                'action_label' => 'View appointments',
                'tone' => 'info',
            ] : null,
            $payoutIssueCount > 0 ? [
                'type' => 'payout_issues',
                'count' => $payoutIssueCount,
                'label' => 'Payout issues',
                'description' => 'Failed or delayed withdrawals need your attention.',
                'href' => route('wallet.withdraw.index', [], false),
                'action_label' => 'Open earnings',
                'tone' => 'warning',
            ] : null,
            (! $user->is_verified && (! $verification || $isRejected)) ? [
                'type' => 'verification_issue',
                'count' => 1,
                'label' => $isRejected ? 'Verification rejected' : 'Verification required',
                'description' => $isRejected
                    ? 'Resubmit your verification to keep your business visible to clients.'
                    : 'Complete verification so clients can discover your business profile.',
                'href' => route('onboarding.verification', [], false),
                'action_label' => $isRejected ? 'Resubmit' : 'Verify now',
                'tone' => 'danger',
            ] : null,
        ])->filter()->values();
    }

    /**
     * Each day of this week, split into money earned and visits still booked.
     *
     * @return Collection<int, array{label: string, date: string, earned: float, booked: float, is_today: bool}>
     */
    private function revenueThisWeek(User $user, CarbonImmutable $now): Collection
    {
        $weekStart = $now->startOfWeek();
        $weekAppointments = $user->appointmentsAsProvider()
            ->whereIn('status', [...self::EARNED_STATUSES, ...self::BOOKED_STATUSES])
            ->whereBetween('start_time', [$weekStart, $weekStart->endOfWeek()])
            ->get(['start_time', 'price', 'status']);

        return collect(range(0, 6))->map(function (int $offset) use ($weekStart, $weekAppointments): array {
            $day = $weekStart->addDays($offset);
            $dayAppointments = $weekAppointments->filter(fn (Appointment $appointment) => $appointment->start_time->isSameDay($day));

            return [
                'label' => $day->format('D'),
                'date' => $day->toDateString(),
                'earned' => (float) $dayAppointments->whereIn('status', self::EARNED_STATUSES)->sum('price'),
                'booked' => (float) $dayAppointments->whereIn('status', self::BOOKED_STATUSES)->sum('price'),
                'is_today' => $day->isToday(),
            ];
        })->values();
    }

    /**
     * @return array{count: int, expected_revenue: float}
     */
    private function today(User $user, CarbonImmutable $now): array
    {
        $todayAppointments = $user->appointmentsAsProvider()
            ->whereIn('status', [...self::EARNED_STATUSES, ...self::BOOKED_STATUSES])
            ->whereBetween('start_time', [$now->startOfDay(), $now->endOfDay()]);

        return [
            'count' => (clone $todayAppointments)->count(),
            'expected_revenue' => (float) (clone $todayAppointments)->sum('price'),
        ];
    }
}
