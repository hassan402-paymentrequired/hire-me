<?php

namespace App\Jobs;

use App\Models\Appointment;
use App\Models\Service;
use App\Notifications\AppointmentCancelledProviderNoConfirmNotification;
use App\Notifications\BookingPaymentDueNotification;
use App\Services\BookingCheckoutService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AutoCancelUnconfirmedAppointmentJob implements ShouldQueue
{
    use Queueable;

    /**
     * Threshold: cancel pending appointments that start within this many hours
     * and provider has not confirmed.
     */
    protected const HOURS_BEFORE_START = 1;

    /**
     * Repeat visits must be paid for at least this many hours before they start.
     */
    public const UNPAID_HOURS_BEFORE_START = 24;

    /**
     * Minimum time (minutes) the provider must have had to respond before we auto-cancel.
     * Prevents cancelling appointments that were just booked (e.g. 1 hour before closing).
     */
    protected const MIN_GRACE_PERIOD_MINUTES = 60;

    public function handle(): void
    {
        $this->cancelUnpaidVisits();

        $threshold = now()->addHours(self::HOURS_BEFORE_START);
        $graceCutoff = now()->subMinutes(self::MIN_GRACE_PERIOD_MINUTES);

        Appointment::query()
            ->with(['provider.businessProfile', 'client', 'services', 'service'])
            ->where('status', 'pending')
            ->where(fn ($query) => $query->whereNull('escrow_status')->orWhere('escrow_status', '!=', 'pending'))
            ->where('start_time', '>', now())
            ->where('start_time', '<=', $threshold)
            ->where('created_at', '<=', $graceCutoff)
            ->chunk(100, function ($appointments) {
                $appointments->each(function (Appointment $appointment) {
                    try {
                        $this->cancelAndNotify($appointment);
                    } catch (\Exception $e) {
                        Log::error('Failed to auto-cancel unconfirmed appointment', [
                            'appointment_id' => $appointment->id,
                            'error' => $e->getMessage(),
                            'trace' => $e->getTraceAsString(),
                        ]);
                    }
                });
            });
    }

    /**
     * Frees up slots reserved for repeat visits the client never paid for.
     */
    private function cancelUnpaidVisits(): void
    {
        Appointment::query()
            ->with(['provider.businessProfile', 'client', 'services'])
            ->where('status', 'pending')
            ->where('escrow_status', 'pending')
            ->where('start_time', '<=', now()->addHours(self::UNPAID_HOURS_BEFORE_START))
            ->lazyById()
            ->each(function (Appointment $appointment): void {
                $isCancelled = DB::transaction(function () use ($appointment): bool {
                    $locked = Appointment::lockForUpdate()->findOrFail($appointment->id);

                    return $locked->status === 'pending' && $locked->isAwaitingPayment() && $appointment->update([
                        'status' => 'cancelled',
                        'cancelled_by' => 'system',
                        'cancellation_reason' => 'The visit was not paid for in time.',
                    ]);
                });

                if ($isCancelled) {
                    $appointment->client->notify(new BookingPaymentDueNotification($appointment, isExpired: true));
                }
            });
    }

    protected function cancelAndNotify(Appointment $appointment): void
    {
        DB::beginTransaction();
        try {
            $appointment->update([
                'status' => 'cancelled',
                'cancelled_by' => 'system',
                'cancellation_reason' => 'Provider did not confirm appointment in time.',
            ]);

            app(BookingCheckoutService::class)->refundHeld(
                $appointment,
                'Full refund - provider did not confirm in time'
            );

            $similarProviders = $this->findSimilarProviders($appointment, 5);

            $appointment->client->notify(new AppointmentCancelledProviderNoConfirmNotification(
                $appointment->fresh(['provider.businessProfile', 'services']),
                $similarProviders
            ));

            DB::commit();

            DeleteGoogleCalendarEventJob::dispatch($appointment->id);

            Log::info('Auto-cancelled unconfirmed appointment', [
                'appointment_id' => $appointment->id,
                'client_id' => $appointment->client_id,
                'provider_id' => $appointment->provider_id,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Find up to $limit similar providers (same category) excluding the original provider.
     */
    protected function findSimilarProviders(Appointment $appointment, int $limit = 5): array
    {
        $serviceIds = $appointment->services->pluck('id')->merge([$appointment->service_id])->filter()->unique();
        $categoryIds = Service::whereIn('id', $serviceIds)->pluck('category_id')->filter()->unique()->values();

        if ($categoryIds->isEmpty()) {
            $categoryIds = Service::where('provider_id', $appointment->provider_id)
                ->pluck('category_id')
                ->filter()
                ->unique()
                ->values();
        }

        $providersQuery = \App\Models\User::whereHas('businessProfile', fn ($q) => $q->where('is_demo', false))
            ->where('is_verified', true)
            ->where('id', '!=', $appointment->provider_id)
            ->with(['businessProfile', 'services' => fn ($q) => $q->where('status', 'active')]);

        if ($categoryIds->isNotEmpty()) {
            $providersQuery->whereHas('services', function ($q) use ($categoryIds) {
                $q->whereIn('category_id', $categoryIds)->where('status', 'active');
            });
        }

        $providers = $providersQuery->limit($limit)->get();

        return $providers->map(function ($provider) use ($categoryIds) {
            $bp = $provider->businessProfile;
            $services = $categoryIds->isNotEmpty()
                ? $provider->services->whereIn('category_id', $categoryIds)
                : $provider->services;
            $minPrice = $services->min('price');

            return [
                'id' => $provider->id,
                'name' => $bp->business_name ?? $provider->name,
                'slug' => $bp->slug,
                'services_count' => $provider->services->count(),
                'min_price' => $minPrice ? number_format((float) $minPrice, 0) : null,
                'url' => url("/provider/{$bp->slug}"),
            ];
        })->values()->toArray();
    }
}
