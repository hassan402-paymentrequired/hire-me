<?php

namespace App\Http\Controllers\Provider\Schedule;

use App\Enum\AppointmentStatusEnum;
use App\Http\Controllers\Controller;
use App\Jobs\DeleteGoogleCalendarEventJob;
use App\Models\Appointment;
use App\Models\BookingMessage;
use App\Models\Report;
use App\Models\WorkHour;
use App\Notifications\AppointmentConfirmedNotification;
use App\Notifications\AwaitingClientConfirmation;
use App\Services\BookingCheckoutService;
use App\Support\ProviderSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ScheduleController extends Controller
{
    private function managedProvider()
    {
        return auth_user();
    }

    private function providerAppointmentsQuery()
    {
        return Appointment::where('provider_id', $this->managedProvider()?->id);
    }

    public function calendar(Request $request)
    {
        $provider = $this->managedProvider();

        $startDate = rescue(
            fn () => \Carbon\Carbon::parse($request->string('start_date')->toString() ?: 'now'),
            now(),
            report: false,
        )->startOfWeek();

        $endDate = $startDate->copy()->endOfWeek();

        $appointments = $provider->appointmentsAsProvider()
            ->with(['service', 'services', 'client', 'teamMember.user'])
            ->whereBetween('start_time', [$startDate, $endDate])
            ->orderBy('start_time', 'asc')
            ->get();

        $monthStart = $startDate->copy()->startOfMonth();
        $monthEnd = $startDate->copy()->endOfMonth();

        $bookedDays = $provider->appointmentsAsProvider()
            ->where('status', '!=', 'cancelled')
            ->whereBetween('start_time', [$monthStart, $monthEnd])
            ->pluck('start_time')
            ->map(fn ($startTime) => \Carbon\Carbon::parse($startTime)->toDateString())
            ->unique()
            ->values();

        $settings = ProviderSettings::resolve($provider->businessProfile?->settings);

        return Inertia::render('provider/schedule/calendar', [
            'appointments' => $appointments,
            'currentWeekStart' => $startDate->toIso8601String(),
            'businessHours' => WorkHour::weeklyScheduleFor($provider->id),
            'holidays' => $settings['holidays'] ?? [],
            'bookedDays' => $bookedDays,
        ]);
    }

    public function appointments(Request $request)
    {
        $provider = $this->managedProvider();
        $search = $request->search ?? null;
        $status = $request->status ?? null;

        $query = $provider->appointmentsAsProvider()->with(['services', 'client', 'teamMember.user'])
            ->when($search, function ($q, $search) {
                $q->whereHas('client', function ($q2) use ($search) {
                    $q2->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($status && $status !== 'all', function ($q) use ($status) {
                $q->where('status', $status);
            });

        $appointments = $query->orderByDesc('start_time')->paginate(10)->withQueryString();

        $countsByStatus = $provider->appointmentsAsProvider()
            ->when($search, function ($q, $search) {
                $q->whereHas('client', function ($q2) use ($search) {
                    $q2->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statusCounts = [
            'all' => (int) $countsByStatus->sum(),
            'pending' => (int) ($countsByStatus['pending'] ?? 0),
            'confirmed' => (int) ($countsByStatus['confirmed'] ?? 0),
            'completed' => (int) ($countsByStatus['completed'] ?? 0),
            'cancelled' => (int) ($countsByStatus['cancelled'] ?? 0),
        ];

        $focusedAppointment = $request->filled('appointment')
            ? $provider->appointmentsAsProvider()
                ->with(['services', 'client', 'teamMember.user'])
                ->find($request->string('appointment')->toString())
            : null;

        return Inertia::render('provider/schedule/appointments', [
            'appointments' => $appointments,
            'filters' => $request->only(['search', 'status']),
            'statusCounts' => $statusCounts,
            'focusedAppointment' => $focusedAppointment,
        ]);
    }

    public function confirmAppointment($id)
    {
        $appointment = $this->providerAppointmentsQuery()
            ->where('status', 'pending')
            ->findOrFail($id);

        if ($appointment->isAwaitingPayment()) {
            return back()->with('error-toast', 'The client hasn’t paid for this visit yet. You can confirm it once they do.');
        }

        try {
            DB::beginTransaction();

            $appointment->update(['status' => 'confirmed']);

            DB::commit();

            $appointment->client->notify(new AppointmentConfirmedNotification($appointment));

            if (request()->boolean('return_back')) {
                return back()->with('success-toast', 'Appointment confirmed successfully.');
            }

            return to_route('provider.appointments.show', ['id' => $appointment->id])->with('success-toast', 'Appointment confirmed successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error-toast', 'Failed to confirm appointment: '.$e->getMessage());
        }
    }

    public function cancelAppointment(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $appointment = $this->providerAppointmentsQuery()
            ->where('status', '!=', 'cancelled')
            ->findOrFail($id);

        $canCancel = $appointment->start_time->isFuture() && ! in_array($appointment->status, ['cancelled', 'completed']);

        if (! $canCancel) {
            return back()->with('error-toast', 'You cannot cancel a past appointment.');
        }

        try {
            DB::beginTransaction();

            $appointment->update([
                'status' => 'cancelled',
                'cancellation_reason' => $request->reason,
                'cancelled_by' => 'provider',
            ]);

            app(BookingCheckoutService::class)->refundHeld($appointment, 'Full refund - provider cancelled booking');

            DB::commit();

            DeleteGoogleCalendarEventJob::dispatch($appointment->id);

            $appointment->client->notify(new \App\Notifications\AppointmentCancelledNotification($appointment, 'provider'));

            return back()->with('success-toast', 'Appointment cancelled successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error-toast', 'Failed to cancel appointment: '.$e->getMessage());
        }
    }

    public function completeAppointment($id)
    {
        $appointment = $this->providerAppointmentsQuery()
            ->whereIn('status', ['confirmed', 'pending', 'pending_completion'])
            ->findOrFail($id);

        if ($appointment->isAwaitingPayment()) {
            return back()->with('error-toast', 'The client hasn’t paid for this visit, so it can’t be completed.');
        }

        try {
            DB::beginTransaction();

            // Mark provider approval
            $appointment->update([
                'provider_approved' => true,
                'provider_approved_at' => now(),
            ]);

            // Refresh to get latest values
            $appointment->refresh();

            // If client has already approved, mark as completed, but do not handle payment here.
            // Payment is either released immediately when the client completes,
            // or automatically by the scheduled job after the grace period.
            if ($appointment->client_approved) {
                $appointment->update(['status' => 'completed']);
            } else {
                $appointment->update(['status' => 'pending_completion']);
                $appointment->client->notify(new AwaitingClientConfirmation($appointment));
            }

            DB::commit();

            if ($appointment->client_approved && $appointment->provider_approved) {
                return back()->with('success-toast', 'Appointment completed. Payment will be or has been released automatically.');
            }

            return back()->with('success-toast', 'Marked as done. We’ve asked the client to confirm.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error-toast', 'Failed to complete appointment: '.$e->getMessage());
        }
    }

    public function showAppointment($id)
    {
        $appointment = $this->providerAppointmentsQuery()
            ->with(['client', 'services', 'provider.businessProfile', 'teamMember.user'])
            ->findOrFail($id);

        $provider = $appointment->provider;
        $bp = $provider?->businessProfile;

        $canCancel = $appointment->start_time->isFuture() && ! in_array($appointment->status, ['cancelled', 'completed']);
        $canComplete = ! in_array($appointment->status, ['cancelled', 'completed']) && $appointment->start_time->isPast();
        $canReportClient = $appointment->start_time->isPast();

        $waitingForClientApproval = ($appointment->status === AppointmentStatusEnum::PENDING_COMPLETION->value) && ! $appointment->client_approved;

        return Inertia::render('provider/schedule/appointment-details', [
            'appointment' => [
                'id' => $appointment->id,
                'client_name' => $appointment->client?->name ?? 'Guest',
                'email' => $appointment->client?->email ?? $appointment->client_email ?? null,
                'services' => $appointment->services->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'price' => '₦'.number_format($s->price, 0),
                    'duration_minutes' => $s->duration_minutes,
                ]),
                'start_time' => $appointment->start_time->format('M d, Y g:i A'),
                'end_time' => $appointment->end_time->format('M d, Y g:i A'),
                'total_duration_minutes' => $appointment->services->sum('duration_minutes'),
                'status' => $appointment->status,
                'price' => '₦'.number_format($appointment->price, 2),
                'payment_method' => $appointment->payment_method,
                'notes' => $appointment->notes,
                'team_member' => $appointment->teamMember?->user ? [
                    'id' => $appointment->teamMember->id,
                    'name' => $appointment->teamMember->user->name,
                    'email' => $appointment->teamMember->user->email,
                    'role' => $appointment->teamMember->role,
                ] : null,
                'created_at' => $appointment->created_at->format('M d, Y'),
                'escrow_status' => $appointment->escrow_status,
                'escrow_amount' => $appointment->escrow_amount,
                'payment_released_at' => $appointment->payment_released_at?->format('M d, Y g:i A'),
                'platform_fee_percent' => $appointment->platform_fee_percent,
                'platform_fee_amount' => $appointment->platform_fee_amount,
                'provider_payout_amount' => $appointment->provider_payout_amount,
                'cancelled_by' => $appointment->cancelled_by,
                'cancellation_reason' => $appointment->cancellation_reason,
                'service_location_source' => $appointment->service_address_source,
                'service_location_label' => $appointment->service_address_label,
                'service_location' => $appointment->service_address
                    ? trim(collect([
                        $appointment->service_address,
                        $appointment->service_address_city,
                        $appointment->service_address_state,
                    ])->filter()->implode(', '))
                    : null,
                'location' => $bp?->address ? trim("{$bp->address}, {$bp->city}, {$bp->state} {$bp->zip_code}") : null,
                'location_phone' => $bp?->phone,
            ],
            'canCancel' => $canCancel,
            'canComplete' => $canComplete,
            'canReportClient' => $canReportClient,
            'waitingForClientApproval' => $waitingForClientApproval,
            'hasOpenReport' => $appointment->hasOpenReport(),
            'payoutHoldHours' => (int) config('fees.payout_hold_hours'),
            'messages' => fn () => BookingMessage::threadFor($appointment, viewerIsClient: false),
        ]);
    }

    public function reportClient(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|max:255',
            'description' => 'required|string|min:20|max:1000',
        ], [
            'description.required' => 'Please provide details about the issue.',
            'description.min' => 'Please provide at least 20 characters of detail.',
        ]);

        $appointment = $this->providerAppointmentsQuery()->findOrFail($id);

        Report::create([
            'appointment_id' => $appointment->id,
            'user_id' => auth()->id(),
            'reason' => $request->reason,
            'description' => $request->description,
        ]);

        return back()->with('success-toast', 'Report submitted successfully. Our team will look into it.');
    }
}
