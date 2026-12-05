<?php

use App\Jobs\CreditCompletedAppointmentDeplay;
use App\Jobs\SendBookingRefundJob;
use App\Models\Admin;
use App\Models\Appointment;
use App\Models\BookingPayment;
use App\Models\BusinessProfile;
use App\Models\Report;
use App\Models\Service;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\ReportResolvedNotification;
use App\Services\BookingCheckoutService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Notification::fake();
    Queue::fake();
    config(['fees.booking_fee_percent' => 10, 'fees.payout_hold_hours' => 24]);

    $this->provider = User::factory()->create(['role' => 'provider', 'is_verified' => true]);
    BusinessProfile::factory()->create(['user_id' => $this->provider->id, 'has_onboarded' => true]);
    $this->client = User::factory()->create(['role' => 'client']);
    $this->admin = Admin::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password', 'role' => 'admin', 'is_active' => true]);

    $this->visit = function (int $hoursSinceEnd, array $attributes = []): Appointment {
        $service = Service::factory()->create(['provider_id' => $this->provider->id]);

        return Appointment::factory()->create([
            'provider_id' => $this->provider->id,
            'client_id' => $this->client->id,
            'service_id' => $service->id,
            'start_time' => now()->subHours($hoursSinceEnd + 1),
            'end_time' => now()->subHours($hoursSinceEnd),
            'status' => 'confirmed',
            'price' => 25000,
            'payment_method' => 'online',
            ...$attributes,
        ]);
    };
    $this->paidVisit = function (int $hoursSinceEnd, array $attributes = []): Appointment {
        $appointment = ($this->visit)($hoursSinceEnd, $attributes);
        $payment = BookingPayment::factory()->create([
            'user_id' => $this->client->id, 'amount' => 25000, 'status' => BookingPayment::STATUS_PAID, 'paid_at' => now(),
        ]);
        app(BookingCheckoutService::class)->hold($payment, $appointment);

        return $appointment->refresh();
    };
    $this->report = fn (Appointment $appointment, ?User $by = null) => Report::create([
        'appointment_id' => $appointment->id, 'user_id' => ($by ?? $this->client)->id, 'reason' => 'no-show', 'description' => 'Nobody came.',
    ]);
    $this->runPayouts = fn () => (new CreditCompletedAppointmentDeplay)->handle();
    $this->earnings = fn () => (float) Wallet::where('user_id', $this->provider->id)->value('balance');
    $this->resolve = function (Report $report, array $data = []) {
        // actingAs() would also make "admin" the default guard, which never happens in the real app.
        auth('admin')->setUser($this->admin);

        return $this->post(route('admin.moderation.reports.resolve', $report->id), ['action_taken' => 'Checked with both sides', ...$data]);
    };
});

it('waits a day before paying the provider', function () {
    $recent = ($this->paidVisit)(23);
    $older = ($this->paidVisit)(25);

    ($this->runPayouts)();

    expect($recent->refresh()->escrow_status)->toBe('held')
        ->and($older->refresh()->escrow_status)->toBe('released')
        ->and($older->status)->toBe('completed')
        ->and(($this->earnings)())->toBe(22500.0);
});

it('keeps a reported payment on hold until the report is resolved', function () {
    $appointment = ($this->paidVisit)(30);
    $this->actingAs($this->client)->post(route('appointments.report', $appointment->id), ['reason' => 'no-show', 'description' => 'Nobody came.']);

    ($this->runPayouts)();
    expect($appointment->refresh()->escrow_status)->toBe('held');

    $this->actingAs($this->client)->post(route('appointments.complete', $appointment->id))->assertSessionHas('error-toast');
    expect($appointment->refresh()->escrow_status)->toBe('held');

    ($this->resolve)(Report::first())->assertSessionHas('success-toast');
    ($this->runPayouts)();
    expect($appointment->refresh()->escrow_status)->toBe('released');
});

it('lets an admin refund the client', function () {
    $appointment = ($this->paidVisit)(2);
    $report = ($this->report)($appointment);
    $second = ($this->report)($appointment, $this->provider);

    ($this->resolve)($report, ['payment_action' => 'refund', 'penalty_applied' => 'warning'])->assertSessionHas('success-toast');

    expect($appointment->refresh()->escrow_status)->toBe('refunded')
        ->and($appointment->status)->toBe('cancelled')
        ->and($report->refresh()->penalty_applied)->toBe('warning')
        ->and($second->refresh()->resolved_at)->not->toBeNull()
        ->and((float) BookingPayment::first()->refunded_amount)->toBe(25000.0)
        ->and(($this->earnings)())->toBe(0.0);
    Queue::assertPushed(SendBookingRefundJob::class, 1);
    Notification::assertSentTo([$this->client, $this->provider], ReportResolvedNotification::class);
});

it('lets an admin pay the provider straight away', function () {
    $appointment = ($this->paidVisit)(2);

    ($this->resolve)(($this->report)($appointment), ['payment_action' => 'release'])->assertSessionHas('success-toast');

    expect($appointment->refresh()->escrow_status)->toBe('released')
        ->and($appointment->status)->toBe('completed')
        ->and(($this->earnings)())->toBe(22500.0);
});

it('refuses to move money that is no longer held', function () {
    $appointment = ($this->paidVisit)(30);
    ($this->runPayouts)();
    $report = ($this->report)($appointment);

    ($this->resolve)($report, ['payment_action' => 'refund'])->assertSessionHas('error-toast');

    expect($report->refresh()->resolved_at)->toBeNull()
        ->and($appointment->refresh()->escrow_status)->toBe('released');
});

it('does not resolve the same report twice', function () {
    $report = ($this->report)(($this->paidVisit)(2));
    ($this->resolve)($report);

    ($this->resolve)($report, ['payment_action' => 'refund'])->assertSessionHas('error-toast');

    expect($report->appointment->refresh()->escrow_status)->toBe('held');
});

it('penalises the person reported, not the person reporting', function (string $reporter, string $reported) {
    $report = ($this->report)(($this->visit)(2), $this->{$reporter});

    ($this->resolve)($report, ['penalty_applied' => 'suspend'])->assertSessionHas('success-toast');

    expect($this->{$reported}->refresh()->email_verified_at)->toBeNull()
        ->and($this->{$reporter}->refresh()->email_verified_at)->not->toBeNull();
})->with([['client', 'provider'], ['provider', 'client']]);

it('closes pay-in-person visits the client never confirmed', function () {
    $offline = ['status' => 'pending_completion', 'payment_method' => 'offline'];
    $recent = ($this->visit)(2, $offline);
    $older = ($this->visit)(25, $offline);
    $reported = ($this->visit)(26, $offline);
    ($this->report)($reported);

    ($this->runPayouts)();

    expect($older->refresh()->status)->toBe('completed')
        ->and($recent->refresh()->status)->toBe('pending_completion')
        ->and($reported->refresh()->status)->toBe('pending_completion');
});
