<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Jobs\DeleteGoogleCalendarEventJob;
use App\Jobs\SyncAppointmentToGoogleCalendarJob;
use App\Models\Appointment;
use App\Models\BookingMessage;
use App\Models\BookingPayment;
use App\Models\ClientAddress;
use App\Models\Report;
use App\Models\Service;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\WorkHour;
use App\Notifications\AppointmentCancelledNotification;
use App\Notifications\AppointmentCompletedNotification;
use App\Notifications\AppointmentUpdatedNotification;
use App\Notifications\NewAppoinmentBookedNotification;
use App\Services\BookingAvailabilityService;
use App\Services\BookingCheckoutService;
use App\Services\BookingQuoteService;
use App\Services\PaystackService;
use App\Services\PromoCodeService;
use App\Support\ProviderSettings;
use App\Support\ServiceDeliveryMode;
use App\Support\Subscriptions\SubscriptionFeature;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AppointmentController extends Controller
{
    private const APPOINTMENT_CHANGE_CUTOFF_HOURS = 12;

    private const LATE_CANCELLATION_PENALTY_PERCENT = 10;

    public function __construct(
        private BookingAvailabilityService $availability,
        private BookingQuoteService $quotes,
        private PromoCodeService $promoCodes,
        private BookingCheckoutService $checkouts,
    ) {}

    public static function changeCutoffHours(): int
    {
        return self::APPOINTMENT_CHANGE_CUTOFF_HOURS;
    }

    public function index(Request $request)
    {
        $user = auth_user();
        $statusFilter = $request->get('status', 'active');

        $query = Appointment::where('client_id', $user->id)
            ->with(['provider.businessProfile.images', 'services'])
            ->withExists('review as has_review')
            ->orderBy('start_time', 'desc');

        if ($statusFilter === 'active') {
            $query->whereIn('status', ['pending', 'confirmed', 'pending_completion']);
        } elseif ($statusFilter === 'cancelled') {
            $query->where('status', 'cancelled');
        } elseif ($statusFilter === 'completed') {
            $query->where('status', 'completed');
        }
        // 'all' = no additional filter

        $bookings = $query->get();

        $bookings = $bookings->map(function ($booking) {
            $data = $booking->toArray();
            $bp = $booking->provider?->businessProfile;
            $logoUrl = null;
            if ($bp) {
                $logoImage = $bp->images->where('is_logo', true)->first();
                $path = $logoImage?->image_path ?? $bp->logo_path;
                if ($path) {
                    $logoUrl = \App\Services\FileUploadService::url($path, 'public');
                    if (! $logoUrl) {
                        $logoUrl = '/storage/'.ltrim($path, '/');
                    }
                }
            }
            $data['provider_logo_url'] = $logoUrl;

            return $data;
        });

        $statusCounts = Appointment::where('client_id', $user->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Inertia::render('client/bookings/index', [
            'bookings' => $bookings,
            'statusFilter' => $statusFilter,
            'counts' => [
                'active' => $statusCounts->only(['pending', 'confirmed', 'pending_completion'])->sum(),
                'completed' => (int) $statusCounts->get('completed', 0),
                'cancelled' => (int) $statusCounts->get('cancelled', 0),
                'all' => $statusCounts->sum(),
            ],
        ]);
    }

    public function update(Request $request, $id)
    {
        $appointment = Appointment::where('client_id', auth()->id())
            ->with(['provider.businessProfile', 'services'])
            ->findOrFail($id);

        $request->validate([
            'service_ids' => 'required|array',
            'service_ids.*' => 'exists:services,id',
            'start_time' => 'required|date',
            'notes' => 'nullable|string|max:500',
            'team_member_id' => 'nullable|exists:team_members,id',
            'service_team_members' => 'nullable|array',
            'service_team_members.*' => 'nullable|string',
            'client_address_id' => 'nullable|exists:client_addresses,id',
            'use_business_address' => 'nullable|boolean',
            'set_address_active' => 'nullable|boolean',
        ]);

        return $this->applyUpdate($request, $appointment);
    }

    /**
     * Changes a booking. When the new total is higher the client pays the difference first,
     * then this runs again with that payment.
     */
    private function applyUpdate(Request $request, Appointment $appointment, ?BookingPayment $payment = null): Response
    {
        if (! in_array($appointment->status, ['pending', 'confirmed'], true)) {
            return redirect()
                ->route('client.bookings.show', $appointment->id)
                ->with('error-toast', 'This booking can no longer be changed.');
        }

        // Safety: only allow editing future appointments and at least the cutoff window before start
        $hoursUntilStart = Carbon::now()->diffInHours($appointment->start_time, false);
        if ($hoursUntilStart < self::APPOINTMENT_CHANGE_CUTOFF_HOURS || $appointment->start_time->isPast()) {
            return redirect()
                ->route('client.bookings.show', $appointment->id)
                ->with('error-toast', 'You can only edit this appointment up to '.self::APPOINTMENT_CHANGE_CUTOFF_HOURS.' hours before it starts.');
        }

        $provider = $appointment->provider->load('businessProfile');
        $serviceIds = array_values($request->service_ids);
        $segmentTeamMembers = $this->availability->resolveTeamMembers(
            $provider->id,
            $serviceIds,
            (array) $request->input('service_team_members', []),
            $request->team_member_id,
        );
        if ($segmentTeamMembers === null) {
            return back()->withErrors([
                'team_member_id' => 'The selected team member is no longer available.',
            ]);
        }

        $teamMemberIds = collect($segmentTeamMembers)->map(fn (?TeamMember $member) => $member?->id)->values()->all();
        $uniquePros = array_unique(array_filter($teamMemberIds));
        $sharedTeamMemberId = count($uniquePros) === 1 ? reset($uniquePros) : null;

        $settings = ProviderSettings::resolve($provider->businessProfile->settings ?? []);
        $providerBufferTimeMinutes = (int) ($settings['bufferTime'] ?? 0);

        if ($response = $this->validateServiceLocationForBooking($request, $settings)) {
            return $response;
        }

        $services = Service::whereIn('id', $request->service_ids)->get();

        $originalPrice = (float) $appointment->price;
        // Only the services change, so any home fee or discount agreed at booking stays in the price.
        $totalPrice = max(0, round($originalPrice + (float) $services->sum('price') - (float) $appointment->services->sum('price'), 2));
        $totalDuration = $services->sum('duration_minutes');
        $maxBuffer = ($services->max('buffer_time_minutes') ?? 0) + $providerBufferTimeMinutes;

        $startTime = Carbon::parse($request->start_time);
        $endTime = $startTime->copy()->addMinutes($totalDuration);

        $allowOffHoursRequests = (bool) ($settings['allowOffHoursRequests'] ?? false);
        $inWorkHours = $this->isWithinProviderWorkHours($provider->id, $startTime, $endTime);
        if (! $inWorkHours && ! $allowOffHoursRequests) {
            return back()->with('error-toast', 'The selected time is outside the provider’s working hours.');
        }

        if ($this->availability->conflicts($provider->id, $startTime, $endTime, $maxBuffer, $teamMemberIds, $appointment->id)) {
            return back()->with('error-toast', 'This time slot was just booked. Please select another time.');
        }

        $priceDifference = round($totalPrice - $originalPrice, 2);
        $isPaidOnline = $appointment->escrow_status === 'held'
            || ($appointment->payment_method === 'online' && $appointment->escrow_status === null && $originalPrice === 0.0);
        $amountDue = $isPaidOnline ? max(0, $priceDifference) : 0;

        if ($payment && abs((float) $payment->amount - $amountDue) >= 0.01) {
            return back()->with('error-toast', 'The price changed while you were paying. Please try again.');
        }

        if ($amountDue > 0 && ! $payment) {
            return $this->startCheckout($amountDue, BookingPayment::PURPOSE_UPDATE, $request->except(['_token', '_method']), $appointment);
        }

        try {
            DB::beginTransaction();

            $changesSummary = [];

            // The booking may have been cancelled while the client was paying.
            if (Appointment::lockForUpdate()->findOrFail($appointment->id)->status === 'cancelled') {
                DB::rollBack();

                return back()->with('error-toast', 'This booking can no longer be changed.');
            }

            if ($payment) {
                $this->checkouts->hold($payment, $appointment);
            } elseif ($isPaidOnline && $priceDifference < 0) {
                $this->checkouts->refundPart($appointment, abs($priceDifference), 'Partial refund for updated booking');
            }

            $autoConfirm = ($settings['autoConfirm'] ?? $settings['auto_confirm'] ?? false);
            if (! $inWorkHours && $allowOffHoursRequests) {
                $autoConfirm = false;
            }
            if ($appointment->isAwaitingPayment()) {
                $autoConfirm = false;
            }
            $originalAppointment = $appointment->replicate();
            $originalServiceIds = $appointment->services->pluck('id')->toArray();

            $appointment->update([
                'start_time' => $startTime,
                'end_time' => $endTime,
                'buffer_time_minutes' => $maxBuffer,
                'status' => $autoConfirm ? 'confirmed' : 'pending',
                'price' => $totalPrice,
                'notes' => $request->notes,
                'team_member_id' => $sharedTeamMemberId,
                'provider_approved' => $autoConfirm,
                'provider_approved_at' => $autoConfirm ? now() : null,
                ...$this->resolveAppointmentServiceAddressData(
                    auth_user(),
                    ...$this->serviceAddressInputsForBooking($request, $settings),
                ),
            ]);
            $appointment->services()->sync(
                collect($segmentTeamMembers)->mapWithKeys(fn (?TeamMember $member, string $serviceId) => [
                    $serviceId => ['team_member_id' => $member?->id],
                ])->all(),
            );

            $message = 'Appointment updated successfully!';

            // Build change summary for provider notification
            $newServiceIds = $request->service_ids;
            sort($originalServiceIds);
            sort($newServiceIds);

            if ($originalServiceIds !== $newServiceIds) {
                $addedServiceIds = array_diff($newServiceIds, $originalServiceIds);
                $removedServiceIds = array_diff($originalServiceIds, $newServiceIds);

                $addedServices = $services->whereIn('id', $addedServiceIds)->pluck('name')->implode(', ');
                $removedServices = Service::whereIn('id', $removedServiceIds)->pluck('name')->implode(', ');

                if ($addedServices) {
                    $changesSummary[] = "Client added service(s): {$addedServices}.";
                }
                if ($removedServices) {
                    $changesSummary[] = "Client removed service(s): {$removedServices}.";
                }
            }

            if (! $originalAppointment->start_time->equalTo($startTime)) {
                $changesSummary[] = sprintf(
                    'Start time changed from %s to %s.',
                    $originalAppointment->start_time->format('M j, Y g:i A'),
                    $startTime->format('M j, Y g:i A'),
                );
            }

            if ($originalAppointment->notes !== $request->notes) {
                $changesSummary[] = 'Appointment notes were updated.';
            }

            if ($originalPrice !== $totalPrice) {
                $changesSummary[] = sprintf(
                    'Total price changed from ₦%s to ₦%s.',
                    number_format($originalPrice, 2),
                    number_format($totalPrice, 2),
                );
            }

            DB::commit();

            SyncAppointmentToGoogleCalendarJob::dispatch($appointment->id);

            if (! empty($changesSummary)) {
                $appointment->provider->notify(new AppointmentUpdatedNotification($appointment, $changesSummary));
            }

            return redirect()
                ->route('client.bookings.show', $appointment->id)
                ->with('success-toast', $message);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Appointment update failed', ['error' => $e->getMessage()]);

            return back()->with('error-toast', 'We could not update your appointment. Please try again.');
        }
    }

    public function show($id)
    {
        $appointment = Appointment::where('client_id', auth()->id())
            ->with(['provider.businessProfile', 'services' => fn ($query) => $query->withPivot('team_member_id'), 'review', 'teamMember.user'])
            ->findOrFail($id);

        $parent = $appointment->recurrence_parent_id
            ? Appointment::find($appointment->recurrence_parent_id)
            : ($appointment->isRecurrenceParent() ? $appointment : null);

        // The next visit is only added once the last one starts, so a running series counts even with nothing booked yet.
        $hasFutureRecurrences = $parent
            && ! $parent->recurrence_stopped_at
            && $parent->status !== 'cancelled'
            && (! $parent->recurrence_end_date || $parent->recurrence_end_date->endOfDay()->isFuture())
            && (! $parent->recurrence_count || $parent->recurrenceChildren()->count() + 1 < $parent->recurrence_count
                || $parent->recurrenceChildren()->where('start_time', '>', now())->where('status', '!=', 'cancelled')->exists());

        $providerId = $appointment->provider_id;
        $settings = ProviderSettings::resolve($appointment->provider->businessProfile->settings ?? []);
        $serviceTeamMembers = [];
        foreach ($appointment->services as $service) {
            $proId = $service->pivot->team_member_id ?? $appointment->team_member_id;
            $serviceTeamMembers[$service->id] = $proId ? (string) $proId : '';
        }

        return Inertia::render('client/bookings/show', [
            'booking' => [
                ...$appointment->toArray(),
                'service_address_source' => $appointment->service_address_source,
                'service_address_label' => $appointment->service_address_label,
                'service_address' => $appointment->service_address,
                'service_address_city' => $appointment->service_address_city,
                'service_address_state' => $appointment->service_address_state,
            ],
            'hasFutureRecurrences' => $hasFutureRecurrences,
            'providerRating' => [
                'average' => round((float) $appointment->provider->reviewsReceived()->avg('rating'), 1),
                'count' => $appointment->provider->reviewsReceived()->count(),
            ],
            'policy' => [
                'changeCutoffHours' => self::APPOINTMENT_CHANGE_CUTOFF_HOURS,
                'latePenaltyPercent' => self::LATE_CANCELLATION_PENALTY_PERCENT,
            ],
            'rescheduleOptions' => [
                'serviceTeamMembers' => $serviceTeamMembers,
                'settings' => $settings,
                'closedDays' => $this->closedWeekdays($providerId),
                'popularHours' => $this->popularBookingHours($providerId),
            ],
            'openReschedule' => (bool) session('openReschedule'),
            'hasOpenReport' => $appointment->hasOpenReport(),
            'messages' => fn () => BookingMessage::threadFor($appointment, viewerIsClient: true),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'provider_id' => 'required|exists:users,id',
            'service_ids' => 'required|array',
            'service_ids.*' => 'exists:services,id',
            'start_time' => 'required|date',
            'payment_option' => 'nullable|in:online,offline,card',
            'notes' => 'nullable|string|max:500',
            'team_member_id' => 'nullable|exists:team_members,id',
            'service_team_members' => 'nullable|array',
            'service_team_members.*' => 'nullable|string',
            'promo_code' => 'nullable|string|max:32',
            'recurrence_pattern' => 'nullable|in:weekly,bi_weekly,monthly',
            'recurrence_end_date' => 'nullable|date|after:today',
            'recurrence_count' => 'nullable|integer|min:2|max:52',
            'discount_percent' => 'nullable|numeric|min:0|max:100',
            'client_address_id' => 'nullable|exists:client_addresses,id',
            'use_business_address' => 'nullable|boolean',
            'set_address_active' => 'nullable|boolean',
        ], [
            'provider_id.required' => 'Please select a provider.',
            'provider_id.exists' => 'The selected provider is no longer available.',
            'service_ids.required' => 'Please select at least one service to book.',
            'service_ids.*.exists' => 'One or more selected services are no longer available. Please refresh and try again.',
            'start_time.required' => 'Please select a date and time for your appointment.',
            'start_time.date' => 'The selected time is invalid. Please choose another slot.',
        ]);

        return $this->placeBooking($request);
    }

    /**
     * Paystack sends the client back here after a card or bank transfer payment.
     */
    public function checkoutCallback(Request $request): Response
    {
        $reference = (string) ($request->query('reference') ?? $request->query('trxref'));
        $payment = BookingPayment::where('reference', $reference)->where('user_id', auth()->id())->first();

        if (! $payment) {
            return to_route('client.bookings.index')->with('error-toast', 'We couldn’t find that payment. If you were charged, please contact support.');
        }

        return $this->checkouts->settleOnce($payment, fn (): Response => $this->settlePayment($payment->refresh()));
    }

    /**
     * Puts a payment towards its booking, or sends it back if the booking can't go ahead.
     * Runs from both the browser callback and the Paystack webhook, whichever arrives first.
     */
    public function settlePayment(BookingPayment $payment): Response
    {
        if ($payment->applied_at) {
            return $payment->purpose === BookingPayment::PURPOSE_BOOKING
                ? to_route('client.bookings.booked', $payment->appointment_id)
                : to_route('client.bookings.show', $payment->appointment_id);
        }

        if ($payment->isSettled()) {
            return to_route('client.bookings.index')->with('error-toast', 'That booking didn’t go ahead, so your payment is being refunded.');
        }

        $returnUrl = $this->checkoutReturnUrl($payment);

        if (! $payment->isPaid()) {
            $verification = app(PaystackService::class)->verifyTransaction($payment->reference);
            $status = $verification['status'] ?? null;

            if (in_array($status, ['pending', 'ongoing', 'processing', 'queued'], true)) {
                return to_route('client.bookings.index')->with('success-toast', 'We’re waiting for your bank to confirm the payment. Your booking will show here once it arrives.');
            }

            if (! $verification['success'] || $status !== 'success') {
                return redirect($returnUrl)->with('error-toast', 'Your payment didn’t go through, so nothing was booked. Please try again.');
            }

            $this->checkouts->markPaid($payment, (float) $verification['amount']);
        }

        $error = null;
        $response = null;

        try {
            $response = $this->applyPayment($payment);
        } catch (ValidationException $exception) {
            $error = collect($exception->errors())->flatten()->first();
        } catch (Throwable $exception) {
            report($exception);
        }

        if ($response && $payment->refresh()->applied_at) {
            return $response;
        }

        $this->checkouts->refundUnused($payment, 'Booking could not be completed');
        $error ??= session('error-toast') ?? session('errors')?->first() ?? 'We couldn’t place the booking.';

        return redirect($returnUrl)->with('error-toast', $error.' Your payment is being refunded.');
    }

    private function applyPayment(BookingPayment $payment): Response
    {
        $request = Request::create(route('appointments.store'), 'POST', $payment->payload ?? []);

        if ($payment->purpose === BookingPayment::PURPOSE_BOOKING) {
            return $this->placeBooking($request, $payment);
        }

        $appointment = Appointment::where('client_id', $payment->user_id)
            ->with(['provider.businessProfile', 'services'])
            ->findOrFail($payment->appointment_id);

        return $payment->purpose === BookingPayment::PURPOSE_UPDATE
            ? $this->applyUpdate($request, $appointment, $payment)
            : $this->applyVisitPayment($appointment, $payment);
    }

    private function checkoutReturnUrl(BookingPayment $payment): string
    {
        if ($payment->appointment_id) {
            return route('client.bookings.show', $payment->appointment_id);
        }

        $slug = User::with('businessProfile')->find($payment->payload['provider_id'] ?? null)?->businessProfile?->slug;

        return $slug ? route('marketplace.booking', ['slug' => $slug]) : route('client.bookings.index');
    }

    /**
     * Pay for a visit that is already reserved, such as the next one in a series.
     */
    public function pay(string $id): Response
    {
        $appointment = Appointment::where('client_id', auth()->id())->findOrFail($id);

        if ($appointment->status !== 'pending' || ! $appointment->isAwaitingPayment() || $appointment->start_time->isPast()) {
            return back()->with('error-toast', 'This booking doesn’t need a payment.');
        }

        return $this->startCheckout((float) $appointment->price, BookingPayment::PURPOSE_VISIT, appointment: $appointment);
    }

    private function applyVisitPayment(Appointment $appointment, BookingPayment $payment): Response
    {
        $isApplied = DB::transaction(function () use ($appointment, $payment): bool {
            $locked = Appointment::lockForUpdate()->findOrFail($appointment->id);

            if ($locked->status !== 'pending' || ! $locked->isAwaitingPayment() || abs((float) $locked->price - (float) $payment->amount) >= 0.01) {
                return false;
            }

            $settings = ProviderSettings::resolve($appointment->provider->businessProfile->settings ?? []);
            $autoConfirm = (bool) ($settings['autoConfirm'] ?? $settings['auto_confirm'] ?? false);

            $this->checkouts->hold($payment, $locked);
            $locked->update([
                'status' => $autoConfirm ? 'confirmed' : 'pending',
                'provider_approved' => $autoConfirm,
                'provider_approved_at' => $autoConfirm ? now() : null,
            ]);

            return true;
        });

        if (! $isApplied) {
            return back()->with('error-toast', 'This visit was cancelled, changed or already paid for.');
        }

        SyncAppointmentToGoogleCalendarJob::dispatch($appointment->id);
        $appointment->provider->notify(new NewAppoinmentBookedNotification($appointment->refresh()));

        return to_route('client.bookings.show', $appointment->id)->with('success-toast', 'Payment received. Your visit is booked.');
    }

    protected function placeBooking(Request $request, ?BookingPayment $payment = null): Response
    {
        $provider = User::with('businessProfile')->findOrFail($request->provider_id);
        $client = auth_user();

        if (! $client->canBookProvider($provider)) {
            return back()->with('error-toast', 'You cannot book your own business or a provider workspace you belong to.');
        }

        if (! SubscriptionFeature::canAcceptBookings($provider)) {
            return back()->with('error-toast', 'This business is not taking new bookings right now.');
        }

        $serviceIds = array_values((array) $request->service_ids);
        $segmentTeamMembers = $this->availability->resolveTeamMembers(
            $provider->id,
            $serviceIds,
            (array) $request->input('service_team_members', []),
            $request->team_member_id,
        );
        if ($segmentTeamMembers === null) {
            return back()->withErrors([
                'team_member_id' => 'The selected team member is no longer available.',
            ]);
        }
        $teamMemberIds = collect($segmentTeamMembers)->map(fn (?TeamMember $member) => $member?->id)->values()->all();
        $sharedTeamMemberId = count(array_unique($teamMemberIds)) === 1 ? $teamMemberIds[0] : null;

        $settings = ProviderSettings::forBooking($provider->businessProfile->settings ?? []);

        if ($response = $this->validateServiceLocationForBooking($request, $settings)) {
            return $response;
        }

        $maxPerWeek = $settings['max_bookings_per_week'] ?? null;
        $maxPerMonth = $settings['max_bookings_per_month'] ?? null;
        $maxDaily = $settings['maxDaily'] ?? null;
        $advanceBookingDays = (int) ($settings['advanceBooking'] ?? 30); // days
        $minNoticeHours = isset($settings['minNotice']) ? (int) $settings['minNotice'] : null; // hours
        $allowSameDay = (bool) ($settings['allowSameDay'] ?? false);
        $providerBufferTimeMinutes = (int) ($settings['bufferTime'] ?? 0);
        $allowOffHoursRequests = (bool) ($settings['allowOffHoursRequests'] ?? false);
        $acceptOnlinePayment = (bool) ($settings['accept_online_payment'] ?? true);
        $acceptOfflineBooking = (bool) ($settings['accept_offline_booking'] ?? false);

        $paymentOption = $request->input('payment_option');
        if (! $paymentOption) {
            $paymentOption = $payment || $acceptOnlinePayment ? 'online' : 'offline';
        }
        if ($paymentOption === 'card') {
            $paymentOption = 'online';
        }

        if ($paymentOption === 'online' && ! $acceptOnlinePayment) {
            return back()->withErrors([
                'payment_option' => 'This provider is not accepting online payment for bookings right now.',
            ]);
        }

        if ($paymentOption === 'offline' && ! $acceptOfflineBooking) {
            return back()->withErrors([
                'payment_option' => 'This provider is not accepting unpaid booking requests right now.',
            ]);
        }

        if ($maxPerWeek) {
            $weekStart = Carbon::now()->startOfWeek();
            $weekEnd = Carbon::now()->endOfWeek();
            $weekCount = Appointment::where('client_id', auth()->id())
                ->where('provider_id', $request->provider_id)
                ->whereBetween('start_time', [$weekStart, $weekEnd])
                ->where('status', '!=', 'cancelled')
                ->count();
            if ($weekCount >= $maxPerWeek) {
                return to_route('client.bookings.index')->with('error-toast', "You have reached the maximum of {$maxPerWeek} bookings per week with this provider.");
            }
        }

        if ($maxPerMonth) {
            $monthStart = Carbon::now()->startOfMonth();
            $monthEnd = Carbon::now()->endOfMonth();
            $monthCount = Appointment::where('client_id', auth()->id())
                ->where('provider_id', $request->provider_id)
                ->whereBetween('start_time', [$monthStart, $monthEnd])
                ->where('status', '!=', 'cancelled')
                ->count();
            if ($monthCount >= $maxPerMonth) {
                return to_route('client.bookings.index')->with('error-toast', "You have reached the maximum of {$maxPerMonth} bookings per month with this provider.");
            }
        }

        $services = Service::whereIn('id', $serviceIds)
            ->where('provider_id', $provider->id)
            ->get()
            ->sortBy(fn (Service $service) => array_search($service->id, $serviceIds, true))
            ->values();

        if ($services->count() !== count(array_unique($serviceIds))) {
            return back()->withErrors([
                'service_ids' => 'One or more selected services are no longer available. Please refresh and try again.',
            ]);
        }

        [$serviceClientAddressId, $serviceAtBusinessAddress] = $this->serviceAddressInputsForBooking($request, $settings);
        $promoCode = $this->promoCodes->resolve($provider->id, $request->input('promo_code'));
        // Prices come from the server so the client cannot tamper with discounts or fees.
        $quote = $this->quotes->quote(
            $services,
            $settings,
            isRecurring: (bool) $request->recurrence_pattern,
            atClientLocation: filled($serviceClientAddressId) || $serviceAtBusinessAddress,
            promoCode: $promoCode,
        );
        $originalPrice = $quote['subtotal'];
        $discountPercent = $quote['recurring_discount_percent'];
        $totalPrice = $quote['total'];
        $totalDuration = $services->sum('duration_minutes');
        $maxBuffer = ($services->max('buffer_time_minutes') ?? 0) + $providerBufferTimeMinutes;

        $startTime = Carbon::parse($request->start_time);
        $endTime = $startTime->copy()->addMinutes($totalDuration);

        // Enforce provider booking rules server-side (don't rely on the UI).
        $maxDate = Carbon::now()->addDays($advanceBookingDays)->endOfDay();
        if ($startTime->gt($maxDate)) {
            return back()->with('error-toast', "Bookings can only be made up to {$advanceBookingDays} days in advance.");
        }

        if (! $allowSameDay && $startTime->isToday()) {
            return back()->with('error-toast', 'Same-day bookings are not allowed for this provider.');
        }

        if ($minNoticeHours !== null) {
            $minStart = Carbon::now()->addHours($minNoticeHours);
            if ($startTime->lt($minStart)) {
                return back()->with('error-toast', "Minimum notice period is {$minNoticeHours} hours. Please select a later time.");
            }
        }

        if ($maxDaily) {
            $dailyCount = Appointment::where('provider_id', $request->provider_id)
                ->whereDate('start_time', $startTime->toDateString())
                ->where('status', '!=', 'cancelled')
                ->count();
            if ($dailyCount >= (int) $maxDaily) {
                return back()->with('error-toast', 'This provider has reached the maximum number of appointments for that day. Please choose another day.');
            }
        }

        $inWorkHours = $this->isWithinProviderWorkHours($provider->id, $startTime, $endTime);
        if (! $inWorkHours && ! $allowOffHoursRequests) {
            return back()->with('error-toast', 'The selected time is outside the provider’s working hours.');
        }

        if ($this->availability->conflicts($provider->id, $startTime, $endTime, $maxBuffer, $teamMemberIds)) {
            return back()->with('error-toast', 'This time slot was just booked. Please select another time.');
        }

        if ($payment && abs((float) $payment->amount - $totalPrice) >= 0.01) {
            return back()->with('error-toast', 'The price changed while you were paying. Please book again.');
        }

        if ($paymentOption === 'online' && $totalPrice > 0 && ! $payment) {
            return $this->startCheckout($totalPrice, BookingPayment::PURPOSE_BOOKING, $request->except(['payment_option', '_token']));
        }

        try {
            DB::beginTransaction();

            $autoConfirm = ($settings['autoConfirm'] ?? $settings['auto_confirm'] ?? false);
            if (! $inWorkHours && $allowOffHoursRequests) {
                $autoConfirm = false;
            }
            if ($paymentOption === 'offline') {
                $autoConfirm = false;
            }
            $appointmentData = [
                'client_id' => auth()->id(),
                'provider_id' => $request->provider_id,
                'service_id' => $services->first()->id,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'buffer_time_minutes' => $maxBuffer,
                'status' => $autoConfirm ? 'confirmed' : 'pending',
                'price' => $totalPrice,
                'home_service_fee' => $quote['home_service_fee'],
                'promo_code_id' => $promoCode?->id,
                'promo_discount_amount' => $quote['promo_discount'],
                'payment_method' => $paymentOption,
                'notes' => $request->notes,
                'team_member_id' => $sharedTeamMemberId,
                'provider_approved' => $autoConfirm,
                'provider_approved_at' => $autoConfirm ? now() : null,
                ...$this->resolveAppointmentServiceAddressData(
                    $client,
                    ...$this->serviceAddressInputsForBooking($request, $settings),
                ),
            ];

            // Add recurrence data if provided
            if ($request->recurrence_pattern) {
                $appointmentData['recurrence_pattern'] = $request->recurrence_pattern;
                $appointmentData['original_price'] = $originalPrice;
                $appointmentData['discount_percent'] = $discountPercent;

                if ($request->recurrence_end_date) {
                    $appointmentData['recurrence_end_date'] = Carbon::parse($request->recurrence_end_date);
                }

                if ($request->recurrence_count) {
                    $appointmentData['recurrence_count'] = $request->recurrence_count;
                }
            }

            if ($promoCode) {
                $this->promoCodes->redeem($promoCode);
            }

            $appointment = Appointment::create($appointmentData);
            $appointment->services()->attach(
                collect($segmentTeamMembers)->map(fn (?TeamMember $member) => ['team_member_id' => $member?->id])->all()
            );

            $message = $request->recurrence_pattern
                ? 'Recurring appointment booked successfully! Future appointments will be created automatically.'
                : 'Appointment booked successfully!';

            if ($payment) {
                $this->checkouts->hold($payment, $appointment);
            }

            if ($paymentOption === 'offline') {
                $message = $request->recurrence_pattern
                    ? 'Recurring booking request submitted successfully. Future appointments will stay pending until reviewed.'
                    : 'Booking request submitted successfully. The provider will review it before confirming.';
            }

            DB::commit();

            SyncAppointmentToGoogleCalendarJob::dispatch($appointment->id);

            $appointment->provider->notify(new NewAppoinmentBookedNotification($appointment));

            return redirect()->route('client.bookings.booked', $appointment->id)
                ->with('success-toast', $message);
        } catch (ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Appointment booking failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            $userMessage = match (true) {
                str_contains($e->getMessage(), 'integrity constraint') => 'This time slot may have just been booked by someone else. Please select a different slot and try again.',
                str_contains($e->getMessage(), 'Connection') => 'We could not process your booking right now due to a connection issue. Please try again in a moment.',
                default => 'We could not complete your booking. Please choose another time and try again. If the problem persists, contact support.',
            };

            $redirectParams = ['slug' => $provider->businessProfile->slug];
            if (! empty($request->service_ids)) {
                $redirectParams['service_ids'] = is_array($request->service_ids)
                    ? implode(',', $request->service_ids)
                    : $request->service_ids;
            }
            if ($request->reschedule_id) {
                $redirectParams['reschedule_id'] = $request->reschedule_id;
            }

            return redirect()->route('marketplace.booking', $redirectParams)
                ->with('error-toast', $userMessage);
        }
    }

    public function cancel(Request $request, $id)
    {
        $request->validate(['reason' => 'nullable|string|max:500']);

        $appointment = Appointment::where('client_id', auth()->id())
            ->where('status', '!=', 'cancelled')
            ->findOrFail($id);

        if ($appointment->start_time->isPast()) {
            return back()->with('error-toast', 'This appointment has already started or passed and can no longer be cancelled.');
        }

        $hoursUntilAppointment = Carbon::now()->diffInHours($appointment->start_time, false);
        $isLateCancellation = $hoursUntilAppointment < self::APPOINTMENT_CHANGE_CUTOFF_HOURS && $hoursUntilAppointment > 0;

        try {
            DB::beginTransaction();

            // Get the parent appointment if this is a child
            $parentAppointment = $appointment->recurrence_parent_id
                ? Appointment::find($appointment->recurrence_parent_id)
                : ($appointment->isRecurrenceParent() ? $appointment : null);

            // Cancel this appointment
            $this->cancelSingleAppointment($appointment, $isLateCancellation);

            if ($request->filled('reason')) {
                $appointment->update(['cancellation_reason' => $request->input('reason')]);
            }

            // If this is a parent recurring appointment, cancel all future children
            if ($parentAppointment && $parentAppointment->id === $appointment->id) {
                $futureChildren = Appointment::where('recurrence_parent_id', $appointment->id)
                    ->where('start_time', '>', now())
                    ->where('status', '!=', 'cancelled')
                    ->get();

                foreach ($futureChildren as $child) {
                    $this->cancelSingleAppointment($child, false); // Future appointments are always early cancellation
                }

                DB::commit();

                DeleteGoogleCalendarEventJob::dispatch($appointment->id);
                foreach ($futureChildren as $child) {
                    DeleteGoogleCalendarEventJob::dispatch($child->id);
                }

                $appointment->provider->notify(new AppointmentCancelledNotification($appointment, 'client'));

                return back()->with('success-toast', 'Recurring appointment series cancelled successfully. All future appointments have been cancelled.');
            }

            DB::commit();

            DeleteGoogleCalendarEventJob::dispatch($appointment->id);

            $appointment->provider->notify(new AppointmentCancelledNotification($appointment, 'client'));

            $message = $isLateCancellation && $appointment->escrow_status === 'forfeited'
                ? 'Appointment cancelled. Because you cancelled less than '.self::APPOINTMENT_CHANGE_CUTOFF_HOURS.' hours before the appointment, a '.self::LATE_CANCELLATION_PENALTY_PERCENT.'% late cancellation fee was applied. The rest is being refunded to the way you paid.'
                : ($appointment->escrow_status === 'refunded'
                    ? 'Appointment cancelled. Your refund is on its way back to the way you paid.'
                    : 'Appointment cancelled successfully.');

            return back()->with('success-toast', $message);
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error-toast', 'Failed to cancel appointment: '.$e->getMessage());
        }
    }

    protected function resolveAppointmentServiceAddressData(
        User $client,
        ?string $clientAddressId,
        bool $useBusinessAddress,
        bool $setAddressActive = true,
    ): array {
        $selectedClientAddress = null;
        if ($clientAddressId) {
            $selectedClientAddress = ClientAddress::query()
                ->where('user_id', $client->id)
                ->find($clientAddressId);

            if (! $selectedClientAddress) {
                abort(422, 'The selected address is no longer available.');
            }
        }

        $businessAddressProfile = null;
        if ($useBusinessAddress) {
            $businessAddressProfile = $client->managedProvider()?->businessProfile;

            if (! $businessAddressProfile?->address) {
                abort(422, 'Your business address is not available right now.');
            }
        }

        if ($selectedClientAddress) {
            if ($setAddressActive) {
                ClientAddress::query()
                    ->where('user_id', $client->id)
                    ->where('id', '!=', $selectedClientAddress->id)
                    ->update(['is_active' => false]);

                $selectedClientAddress->update(['is_active' => true]);
            }

            return [
                'service_address_source' => 'client_address',
                'service_address_label' => $selectedClientAddress->label,
                'service_address' => $selectedClientAddress->address,
                'service_address_city' => $selectedClientAddress->city,
                'service_address_state' => $selectedClientAddress->state,
                'service_address_latitude' => $selectedClientAddress->latitude,
                'service_address_longitude' => $selectedClientAddress->longitude,
            ];
        }

        if ($businessAddressProfile?->address) {
            return [
                'service_address_source' => 'business_address',
                'service_address_label' => $businessAddressProfile->business_name ?: 'Business address',
                'service_address' => $businessAddressProfile->address,
                'service_address_city' => $businessAddressProfile->city,
                'service_address_state' => $businessAddressProfile->state,
                'service_address_latitude' => $businessAddressProfile->latitude,
                'service_address_longitude' => $businessAddressProfile->longitude,
            ];
        }

        return [
            'service_address_source' => null,
            'service_address_label' => null,
            'service_address' => null,
            'service_address_city' => null,
            'service_address_state' => null,
            'service_address_latitude' => null,
            'service_address_longitude' => null,
        ];
    }

    /**
     * Cancel remaining future recurrences in a series (keeps completed/past appointments intact)
     */
    public function cancelRemainingRecurrences($id)
    {
        $user = auth_user();
        $appointment = Appointment::where('client_id', $user->id)
            ->findOrFail($id);

        $parent = $appointment->recurrence_parent_id
            ? Appointment::where('client_id', $user->id)->find($appointment->recurrence_parent_id)
            : ($appointment->isRecurrenceParent() ? $appointment : null);

        if (! $parent) {
            return back()->with('error-toast', 'This is not a recurring appointment.');
        }

        $futureChildren = Appointment::where('recurrence_parent_id', $parent->id)
            ->where('start_time', '>', now())
            ->where('status', '!=', 'cancelled')
            ->get();

        try {
            DB::beginTransaction();

            foreach ($futureChildren as $child) {
                $this->cancelSingleAppointment($child, false);
            }

            $parent->update(['recurrence_stopped_at' => now()]);

            DB::commit();

            foreach ($futureChildren as $child) {
                DeleteGoogleCalendarEventJob::dispatch($child->id);
            }

            return back()->with('success-toast', 'This series has been stopped. Any upcoming visits you paid for will be refunded.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error-toast', 'Failed to cancel: '.$e->getMessage());
        }
    }

    /**
     * Cancel a single appointment and handle upfront payment refund
     */
    protected function cancelSingleAppointment(Appointment $appointment, bool $isLateCancellation): void
    {
        $appointment->update(['status' => 'cancelled', 'cancelled_by' => 'client']);

        $this->checkouts->refundHeld(
            $appointment,
            $isLateCancellation ? 'Partial refund after late cancellation' : 'Full refund for cancelled booking',
            $isLateCancellation ? self::LATE_CANCELLATION_PENALTY_PERCENT : 0,
        );
    }

    public function complete(Request $request, $id)
    {
        $appointment = Appointment::where('client_id', auth()->id())
            ->whereIn('status', ['confirmed', 'pending_completion'])
            ->findOrFail($id);

        // Safety check: only allow completion after the appointment has ended
        if ($appointment->end_time && $appointment->end_time->isFuture()) {
            return back()->with('error-toast', 'You can only mark an appointment as completed after it has ended.');
        }

        if ($appointment->hasOpenReport()) {
            return back()->with('error-toast', 'This booking has been reported. Our team will settle it and let you know.');
        }

        try {
            DB::beginTransaction();

            $user = auth_user();

            // Mark client approval
            $appointment->update([
                'client_approved' => true,
                'client_approved_at' => now(),
            ]);

            // Refresh to get latest values
            $appointment->refresh();

            // New rule: when client marks as completed, release funds immediately
            $this->checkouts->release($appointment, 'Payment released after client completion');

            // Mark appointment as completed for the client
            $appointment->update(['status' => 'completed']);

            if (isset($request->rating)) {
                $appointment->review()->create([
                    'user_id' => $user->id,
                    'provider_id' => $appointment->provider_id,
                    'rating' => $request->rating,
                    'comment' => $request->comment,
                ]);
            }

            DB::commit();

            $appointment->client->notify(new AppointmentCompletedNotification($appointment));

            return back()->with('success-toast', $appointment->escrow_status === 'released'
                ? 'Appointment completed and payment released to provider.'
                : 'Appointment completed.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to complete appointment', ['error' => $e->getMessage()]);

            return back()->with('error-toast', 'Failed to complete appointment: '.$e->getMessage());
        }
    }

    public function reschedule($id): RedirectResponse
    {
        $appointment = Appointment::where('client_id', auth()->id())->findOrFail($id);

        return redirect()
            ->route('client.bookings.show', $appointment->id)
            ->with('openReschedule', true);
    }

    public function edit($id)
    {
        $appointment = Appointment::where('client_id', auth()->id())
            ->with(['provider.businessProfile', 'services' => fn ($query) => $query->withPivot('team_member_id')])
            ->findOrFail($id);

        // Only allow editing for future appointments and at least the cutoff window before start
        $hoursUntilStart = Carbon::now()->diffInHours($appointment->start_time, false);
        if ($hoursUntilStart < self::APPOINTMENT_CHANGE_CUTOFF_HOURS || $appointment->start_time->isPast()) {
            return redirect()
                ->route('client.bookings.show', $appointment->id)
                ->with('error-toast', 'You can only edit this appointment up to '.self::APPOINTMENT_CHANGE_CUTOFF_HOURS.' hours before it starts.');
        }

        $provider = $appointment->provider;
        $businessProfile = $provider->businessProfile;

        $serviceTeamMembers = [];
        foreach ($appointment->services as $service) {
            $proId = $service->pivot->team_member_id ?? $appointment->team_member_id;
            $serviceTeamMembers[$service->id] = $proId ? (string) $proId : '';
        }

        $services = $provider->services()
            ->where('status', 'active')
            ->with('serviceCategory')
            ->get();

        return Inertia::render('client/bookings/edit', [
            'appointment' => [
                'id' => $appointment->id,
                'start_time' => $appointment->start_time->toIso8601String(),
                'end_time' => $appointment->end_time?->toIso8601String(),
                'notes' => $appointment->notes,
                'price' => (float) $appointment->price,
                'service_ids' => $appointment->services->pluck('id')->values()->all(),
                'payment_method' => $appointment->payment_method,
                'escrow_status' => $appointment->escrow_status,
            ],
            'serviceTeamMembers' => $serviceTeamMembers,
            'provider' => [
                'id' => $provider->id,
                'name' => $provider->name,
                'businessName' => $businessProfile->business_name,
                'address' => $businessProfile->address,
                'slug' => $businessProfile->slug,
                'canBook' => true,
                'logo' => $businessProfile->images->where('is_logo', true)->first()?->image_path
                    ? \App\Services\FileUploadService::url($businessProfile->images->where('is_logo', true)->first()->image_path, 'public')
                    : null,
            ],
            'services' => $services->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
                'duration' => $service->duration_minutes,
                'price' => $service->price,
                'categoryId' => $service->service_category_id,
                'categoryName' => $service->serviceCategory?->name,
            ])->values(),
            'teamMembers' => $this->eligibleTeamMembersForProvider($provider),
            'policy' => [
                'changeCutoffHours' => self::APPOINTMENT_CHANGE_CUTOFF_HOURS,
            ],
        ]);
    }

    public function report(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        $appointment = Appointment::where('client_id', auth()->id())->findOrFail($id);

        Report::create([
            'appointment_id' => $appointment->id,
            'user_id' => auth()->id(),
            'reason' => $request->reason,
            'description' => $request->description,
        ]);

        return back()->with('success-toast', $appointment->escrow_status === 'held'
            ? 'Thanks for telling us. We’re holding your payment while our team looks into it.'
            : 'Issue reported successfully. Our team will look into it.');
    }

    public function availableSlots(Request $request)
    {
        $request->validate([
            'provider_id' => 'required|exists:users,id',
            'service_ids' => 'required|array',
            'service_ids.*' => 'exists:services,id',
            'date' => 'required|date',
            'team_member_id' => 'nullable|exists:team_members,id',
            'service_team_members' => 'nullable|array',
            'service_team_members.*' => 'nullable|string',
            'reschedule_id' => 'nullable|exists:appointments,id',
        ]);

        $provider = User::with('businessProfile')->findOrFail($request->provider_id);

        if (! auth_user()->canBookProvider($provider)) {
            return response()->json([
                'slots' => [],
                'message' => 'You cannot book your own business or a provider workspace you belong to.',
            ], 422);
        }

        $teamMembers = $this->availability->resolveTeamMembers(
            $provider->id,
            array_values($request->service_ids),
            (array) $request->input('service_team_members', []),
            $request->team_member_id,
        );

        if ($teamMembers === null) {
            return response()->json([
                'slots' => [],
                'message' => 'The selected team member is no longer available.',
            ], 422);
        }

        return response()->json($this->availability->slotsForDate(
            $provider,
            Service::whereIn('id', $request->service_ids)->get(),
            Carbon::parse($request->date),
            collect($teamMembers)->map(fn (?TeamMember $member) => $member?->id)->values()->all(),
            $request->reschedule_id,
        ));
    }

    /**
     * Keeps the booking details with the payment, then sends the client to Paystack to pay by card or bank transfer.
     *
     * @param  array<string, mixed>  $payload
     */
    private function startCheckout(float $amount, string $purpose, array $payload = [], ?Appointment $appointment = null): Response
    {
        if (! config('features.online_payments')) {
            return back()->with('error-toast', 'Online payment isn’t available right now. Please pay at the visit.');
        }

        $paymentUrl = $this->checkouts->start(auth()->user(), $amount, $purpose, $payload, $appointment);

        if (! $paymentUrl) {
            return back()->with('error-toast', 'We couldn’t open the payment page. Please try again in a moment.');
        }

        return Inertia::location($paymentUrl);
    }

    private function isWithinProviderWorkHours(string $providerId, Carbon $startTime, Carbon $endTime): bool
    {
        $dayOfWeek = $startTime->format('l');

        $workHours = WorkHour::where('provider_id', $providerId)
            ->where('day_of_week', $dayOfWeek)
            ->where('is_closed', false)
            ->get();

        if ($workHours->isEmpty()) {
            return false;
        }

        foreach ($workHours as $workHour) {
            $start = Carbon::parse($startTime->format('Y-m-d').' '.$workHour->start_time);
            $end = Carbon::parse($startTime->format('Y-m-d').' '.$workHour->end_time);

            if ($startTime->lt($start) || $endTime->gt($end)) {
                continue;
            }

            if ($this->overlapsWorkHourBreak($workHour, $startTime, $endTime)) {
                continue;
            }

            return true;
        }

        return false;
    }

    private function overlapsWorkHourBreak(WorkHour $workHour, Carbon $startTime, Carbon $endTime): bool
    {
        if (! $workHour->breaks) {
            return false;
        }

        foreach ($workHour->breaks as $break) {
            $breakStart = Carbon::parse($startTime->format('Y-m-d').' '.$break['start']);
            $breakEnd = Carbon::parse($startTime->format('Y-m-d').' '.$break['end']);

            if ($startTime->lt($breakEnd) && $endTime->gt($breakStart)) {
                return true;
            }
        }

        return false;
    }

    private function resolveSelectedTeamMember(string $providerId, ?string $teamMemberId): ?TeamMember
    {
        if (! $teamMemberId) {
            return null;
        }

        return TeamMember::query()
            ->whereKey($teamMemberId)
            ->where('provider_id', $providerId)
            ->where('is_active', true)
            ->whereNotNull('accepted_at')
            ->first();
    }

    private function eligibleTeamMembersForProvider(User $provider): array
    {
        $teamMembers = TeamMember::query()
            ->where('provider_id', $provider->id)
            ->where('is_active', true)
            ->whereNotNull('accepted_at')
            ->with('user:id,name,email')
            ->get();

        if ($teamMembers->count() <= 1) {
            return [];
        }

        return $teamMembers->map(fn ($member) => [
            'id' => $member->id,
            'name' => $member->user?->name,
            'email' => $member->user?->email,
            'role' => $member->role,
        ])->values()->all();
    }

    protected function validateServiceLocationForBooking(Request $request, array $settings): ?\Illuminate\Http\RedirectResponse
    {
        $mode = ServiceDeliveryMode::resolve($settings);

        if (ServiceDeliveryMode::requiresClientServiceAddress($mode) && ! $request->filled('client_address_id')) {
            return back()->withErrors([
                'client_address_id' => 'Please add your service address so the professional knows where to come.',
            ])->with('error-toast', 'A service address is required for this booking.');
        }

        return null;
    }

    protected function serviceAddressInputsForBooking(Request $request, array $settings): array
    {
        $mode = ServiceDeliveryMode::resolve($settings);

        if ($mode === ServiceDeliveryMode::CLIENT_VISITS_PROVIDER) {
            return [null, false, $request->boolean('set_address_active')];
        }

        return [
            $request->input('client_address_id'),
            $request->boolean('use_business_address'),
            $request->boolean('set_address_active'),
        ];
    }

    /**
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

        if ($openDays->isEmpty()) {
            return [];
        }

        return collect(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'])
            ->diff($openDays)
            ->values()
            ->all();
    }

    /**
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
