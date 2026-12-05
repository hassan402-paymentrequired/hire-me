<?php

use App\Jobs\AutoCancelUnconfirmedAppointmentJob;
use App\Jobs\CreditCompletedAppointmentDeplay;
use App\Jobs\GenerateRecurringAppointments;
use App\Jobs\SendBookingRefundJob;
use App\Models\Appointment;
use App\Models\BookingPayment;
use App\Models\BookingRefund;
use App\Models\BusinessProfile;
use App\Models\Service;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\WorkHour;
use App\Notifications\BookingPaymentDueNotification;
use App\Support\ProviderSettings;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-23 08:00:00'));
    Notification::fake();
    Queue::fake();
    Mail::fake();
    Http::preventStrayRequests();
    config([
        'services.paystack.secret_key' => 'sk_test',
        'services.paystack.public_key' => 'pk_test',
        'services.payengine.provider' => 'paystack',
        'fees.booking_fee_percent' => 10,
    ]);

    $this->provider = User::factory()->create(['role' => 'provider', 'is_verified' => true]);
    $this->profile = BusinessProfile::factory()->create([
        'user_id' => $this->provider->id,
        'has_onboarded' => true,
        'settings' => ProviderSettings::sanitize(['allowSameDay' => true, 'autoConfirm' => true, 'advanceBooking' => '30']),
    ]);
    foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day) {
        WorkHour::create(['provider_id' => $this->provider->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '18:00', 'is_closed' => false]);
    }
    $service = fn (string $name, int $price) => Service::factory()->create(['provider_id' => $this->provider->id, 'name' => $name, 'duration_minutes' => 60, 'price' => $price, 'buffer_time_minutes' => 0]);
    $this->silk = $service('Silk press', 25000);
    $this->gel = $service('Gel manicure', 12000);
    $this->client = User::factory()->create(['role' => 'client']);
});

function fakePaystack(int $amount = 25000, string $status = 'success'): void
{
    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::response(['data' => ['authorization_url' => 'https://checkout.paystack.com/abc']]),
        'api.paystack.co/transaction/verify/*' => Http::response(['data' => ['status' => $status, 'amount' => $amount * 100, 'reference' => 'ref', 'gateway_response' => '']]),
    ]);
}

function paystackWebhook(string $event, array $data): Illuminate\Testing\TestResponse
{
    $body = json_encode(['event' => $event, 'data' => $data]);

    return test()->call('POST', route('paystack.webhook'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test'),
    ], content: $body);
}

function chargeSuccess(BookingPayment $payment): Illuminate\Testing\TestResponse
{
    return paystackWebhook('charge.success', [
        'reference' => $payment->reference,
        'amount' => (int) ($payment->amount * 100),
        'metadata' => ['type' => 'booking_checkout', 'user_id' => $payment->user_id],
    ]);
}

function startBooking(string $start = '2026-11-25T11:00:00'): BookingPayment
{
    test()->actingAs(test()->client)->post(route('appointments.store'), [
        'provider_id' => test()->provider->id,
        'service_ids' => [test()->silk->id],
        'start_time' => $start,
        'payment_option' => 'online',
    ])->assertRedirect('https://checkout.paystack.com/abc');

    return BookingPayment::latest('id')->first();
}

function paidBooking(string $start = '2026-11-25T11:00:00'): Appointment
{
    fakePaystack();
    $payment = startBooking($start);
    chargeSuccess($payment)->assertOk();

    return $payment->fresh()->appointment;
}

/** A booking paid for straight from a wallet balance, as clients did before. */
function walletBooking(array $attributes = []): Appointment
{
    Wallet::where('user_id', test()->client->id)->update(['balance' => 5000, 'escrow_balance' => 25000]);
    $appointment = Appointment::factory()->create([
        'provider_id' => test()->provider->id,
        'client_id' => test()->client->id,
        'service_id' => test()->silk->id,
        'status' => 'confirmed',
        'price' => 25000,
        'escrow_amount' => 25000,
        'escrow_status' => 'held',
        'start_time' => now()->addDays(3),
        'end_time' => now()->addDays(3)->addHour(),
        ...$attributes,
    ]);
    $appointment->services()->attach(test()->silk->id);

    return $appointment;
}

function walletOf(User $user): array
{
    $wallet = Wallet::where('user_id', $user->id)->sole();

    return [(float) $wallet->balance, (float) $wallet->escrow_balance];
}

it('when the client never returns from Paystack then the webhook still places the booking once', function () {
    fakePaystack();
    $payment = startBooking();

    chargeSuccess($payment)->assertOk();
    chargeSuccess($payment)->assertOk();
    $this->actingAs($this->client)->get(route('appointments.checkout.callback', ['reference' => $payment->reference]));

    $appointment = Appointment::sole();
    expect($appointment->client_id)->toBe($this->client->id)
        ->and($appointment->escrow_status)->toBe('held')
        ->and((float) $appointment->escrow_amount)->toBe(25000.0)
        ->and(walletOf($this->client))->toBe([0.0, 25000.0]);
});

it('when the client has an old wallet balance then a new booking does not spend it', function () {
    Wallet::where('user_id', $this->client->id)->update(['balance' => 90000]);

    paidBooking();

    expect(walletOf($this->client))->toBe([90000.0, 25000.0]);
});

it('when the slot is taken while the client is paying then the payment is refunded in full', function () {
    fakePaystack();
    $payment = startBooking();
    Appointment::factory()->create([
        'provider_id' => $this->provider->id, 'client_id' => User::factory()->create()->id, 'service_id' => $this->silk->id,
        'status' => 'confirmed', 'start_time' => '2026-11-25 11:00:00', 'end_time' => '2026-11-25 12:00:00',
    ]);

    $callback = fn () => $this->actingAs($this->client)->get(route('appointments.checkout.callback', ['reference' => $payment->reference]));
    $callback()->assertSessionHas('error-toast', 'This time slot was just booked. Please select another time. Your payment is being refunded.');
    $callback()->assertRedirect(route('client.bookings.index'));

    expect(Appointment::where('client_id', $this->client->id)->exists())->toBeFalse()
        ->and((float) BookingRefund::sole()->amount)->toBe(25000.0)
        ->and(walletOf($this->client))->toBe([0.0, 0.0]);
    Queue::assertPushed(SendBookingRefundJob::class, 1);
});

it('when the bank has not confirmed the transfer yet then nothing is booked or refunded', function () {
    fakePaystack(status: 'pending');
    $payment = startBooking();

    $this->actingAs($this->client)->get(route('appointments.checkout.callback', ['reference' => $payment->reference]))
        ->assertRedirect(route('client.bookings.index'))
        ->assertSessionHas('success-toast');

    expect(Appointment::count())->toBe(0)->and(BookingRefund::count())->toBe(0)->and($payment->fresh()->isPaid())->toBeFalse();
});

it('when the client cancels early then the full payment goes back to the card', function () {
    $appointment = paidBooking();

    $this->actingAs($this->client)->post(route('appointments.cancel', $appointment->id))->assertSessionHas('success-toast');
    $this->actingAs($this->client)->post(route('appointments.cancel', $appointment->id))->assertNotFound();

    expect($appointment->fresh()->escrow_status)->toBe('refunded')
        ->and((float) BookingRefund::sole()->amount)->toBe(25000.0)
        ->and(walletOf($this->client))->toBe([0.0, 0.0]);
});

it('when the client cancels late then the provider keeps 10% once and the rest goes back to the card', function () {
    $appointment = paidBooking('2026-11-23T15:00:00');

    $this->actingAs($this->client)->post(route('appointments.cancel', $appointment->id));

    expect($appointment->fresh()->escrow_status)->toBe('forfeited')
        ->and((float) BookingRefund::sole()->amount)->toBe(22500.0)
        ->and(walletOf($this->client))->toBe([0.0, 0.0])
        ->and(walletOf($this->provider))->toBe([2500.0, 0.0]);
});

it('when a booking paid from an old wallet balance is cancelled then the money returns to the wallet', function () {
    $appointment = walletBooking();

    $this->actingAs($this->client)->post(route('appointments.cancel', $appointment->id));

    expect(walletOf($this->client))->toBe([30000.0, 0.0])->and(BookingRefund::count())->toBe(0);
});

it('when the provider cancels then the client is refunded in full', function () {
    $appointment = paidBooking();

    $this->actingAs($this->provider)
        ->post(route('provider.appointments.cancel', $appointment->id), ['reason' => 'Sick'])
        ->assertSessionHas('success-toast');

    expect((float) BookingRefund::sole()->amount)->toBe(25000.0)->and($appointment->fresh()->escrow_status)->toBe('refunded');
});

it('when the visit is over then the provider is paid once, less the platform fee', function () {
    $appointment = paidBooking();
    $this->travelTo(Carbon::parse('2026-11-26 13:00:00'));

    (new CreditCompletedAppointmentDeplay)->handle();
    (new CreditCompletedAppointmentDeplay)->handle();

    expect($appointment->fresh()->status)->toBe('completed')
        ->and(walletOf($this->client))->toBe([0.0, 0.0])
        ->and(walletOf($this->provider))->toBe([22500.0, 0.0]);
});

it('when the client adds a service then they pay only the difference before it is saved', function () {
    $appointment = paidBooking();
    $this->actingAs($this->client)->put(route('appointments.update', $appointment->id), [
        'service_ids' => [$this->silk->id, $this->gel->id],
        'start_time' => '2026-11-25T11:00:00',
    ])->assertRedirect('https://checkout.paystack.com/abc');
    $payment = BookingPayment::where('purpose', 'update')->sole();

    expect((float) $payment->amount)->toBe(12000.0)->and((float) $appointment->fresh()->price)->toBe(25000.0);

    chargeSuccess($payment)->assertOk();
    $appointment->refresh();

    expect((float) $appointment->price)->toBe(37000.0)
        ->and((float) $appointment->escrow_amount)->toBe(37000.0)
        ->and($appointment->services()->count())->toBe(2);

    $this->actingAs($this->client)->post(route('appointments.cancel', $appointment->id));
    expect(BookingRefund::pluck('amount')->map(fn ($amount) => (float) $amount)->sort()->values()->all())->toBe([12000.0, 25000.0]);
});

it('when the booking is cancelled while the client pays for changes then that payment is refunded', function () {
    $appointment = paidBooking();
    $this->actingAs($this->client)->put(route('appointments.update', $appointment->id), [
        'service_ids' => [$this->silk->id, $this->gel->id],
        'start_time' => '2026-11-25T11:00:00',
    ]);
    $this->actingAs($this->client)->post(route('appointments.cancel', $appointment->id));

    chargeSuccess(BookingPayment::where('purpose', 'update')->sole())->assertOk();

    expect($appointment->fresh()->status)->toBe('cancelled')
        ->and((float) BookingRefund::sum('amount'))->toBe(37000.0)
        ->and(walletOf($this->client))->toBe([0.0, 0.0]);
});

it('when a home-service booking is rescheduled then its fee stays in the price and nothing is refunded', function () {
    $appointment = paidBooking();
    $appointment->update(['price' => 30000, 'escrow_amount' => 30000, 'home_service_fee' => 5000]);

    $this->actingAs($this->client)->put(route('appointments.update', $appointment->id), [
        'service_ids' => [$this->silk->id],
        'start_time' => '2026-11-26T11:00:00',
    ])->assertRedirect(route('client.bookings.show', $appointment->id));

    expect((float) $appointment->fresh()->price)->toBe(30000.0)->and(BookingRefund::count())->toBe(0);
});

function seriesVisit(): Appointment
{
    $parent = paidBooking('2026-11-24T11:00:00');
    $parent->update(['recurrence_pattern' => 'weekly', 'original_price' => 25000, 'discount_percent' => 10]);

    (new GenerateRecurringAppointments)->handle();
    expect(Appointment::count())->toBe(1);

    test()->travelTo(Carbon::parse('2026-11-25 00:00:00'));
    (new GenerateRecurringAppointments)->handle();
    (new GenerateRecurringAppointments)->handle();

    return Appointment::where('recurrence_parent_id', $parent->id)->sole();
}

it('when a repeat visit is due then it is reserved, and confirmed once the client pays', function () {
    $visit = seriesVisit();

    expect($visit->status)->toBe('pending')
        ->and($visit->isAwaitingPayment())->toBeTrue()
        ->and($visit->start_time->toDateTimeString())->toBe('2026-12-01 11:00:00')
        ->and((float) $visit->price)->toBe(22500.0);
    Notification::assertSentTo($this->client, BookingPaymentDueNotification::class, fn ($notification) => ! $notification->isExpired);

    $this->actingAs($this->provider)->post(route('provider.appointments.confirm', $visit->id))->assertSessionHas('error-toast');
    $this->actingAs(User::factory()->create())->post(route('appointments.pay', $visit->id))->assertNotFound();
    $this->actingAs($this->client)->post(route('appointments.pay', $visit->id))->assertRedirect('https://checkout.paystack.com/abc');
    chargeSuccess(BookingPayment::where('purpose', 'visit')->sole())->assertOk();

    expect($visit->fresh()->status)->toBe('confirmed')
        ->and($visit->fresh()->escrow_status)->toBe('held')
        ->and((float) $visit->fresh()->escrow_amount)->toBe(22500.0);
});

it('when a repeat visit is not paid for then it is released and the series carries on', function () {
    $visit = seriesVisit();
    $this->travelTo(Carbon::parse('2026-11-30 11:30:00'));

    (new AutoCancelUnconfirmedAppointmentJob)->handle();
    (new AutoCancelUnconfirmedAppointmentJob)->handle();

    expect($visit->fresh()->status)->toBe('cancelled');
    Notification::assertSentToTimes($this->client, BookingPaymentDueNotification::class, 2);

    $this->travelTo(Carbon::parse('2026-12-02 00:00:00'));
    (new GenerateRecurringAppointments)->handle();
    expect(Appointment::where('status', 'pending')->sole()->start_time->toDateTimeString())->toBe('2026-12-08 11:00:00');
});

it('when a refund is sent then Paystack gets the amount in kobo and the webhook completes it', function () {
    Http::fake(['api.paystack.co/refund' => Http::response(['status' => true, 'message' => 'Refund queued'])]);
    $payment = BookingPayment::factory()->paid()->create();
    $refund = $payment->refunds()->create(['amount' => 22500.50]);

    app()->call([new SendBookingRefundJob($refund), 'handle']);
    app()->call([new SendBookingRefundJob($refund), 'handle']);

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['transaction'] === $payment->reference && $request['amount'] === 2250050);

    paystackWebhook('refund.processed', ['transaction_reference' => $payment->reference, 'amount' => '2250050'])->assertOk();
    expect($refund->fresh()->status)->toBe('processed');
});

it('when a refund goes wrong then it is only retried if no money could have moved', function (Closure $response, string $status, int $retries) {
    Http::fake(['api.paystack.co/refund' => $response]);
    $refund = BookingPayment::factory()->paid()->create()->refunds()->create(['amount' => 25000]);
    $job = new SendBookingRefundJob($refund);

    try {
        app()->call([$job, 'handle']);
    } catch (ConnectionException $exception) {
        $job->failed($exception);
    }
    expect($refund->fresh()->status)->toBe($status);

    $this->artisan('app:retry-failed-booking-refunds')->assertSuccessful();
    Queue::assertPushed(SendBookingRefundJob::class, $retries);
})->with([
    'refused' => [fn () => Http::response(['message' => 'Insufficient balance'], 400), 'failed', 1],
    'server error' => [fn () => Http::response([], 500), 'needs_review', 0],
    'timeout' => [fn () => throw new ConnectionException('Timed out'), 'needs_review', 0],
]);

it('when money is held for a booking then the rest of the balance can be withdrawn, but only once', function () {
    walletBooking();
    Http::fake(['api.paystack.co/transfer' => Http::response(['data' => ['status' => 'pending', 'transfer_code' => 'TRF_1']])]);
    $withdraw = fn () => $this->actingAs($this->client)->post(route('wallet.client.withdraw'), [
        'amount' => 5000, 'recipient_code' => 'RCP_1', 'account_name' => 'Ada', 'bank_name' => 'GTBank',
    ]);

    $withdraw()->assertSessionHas('success-toast');
    $withdraw()->assertSessionHas('error-toast', 'Insufficient balance');

    Http::assertSentCount(1);
    expect(walletOf($this->client))->toBe([0.0, 25000.0]);

    $reference = WalletTransaction::where('type', 'withdrawal')->sole()->reference;
    paystackWebhook('transfer.failed', ['reference' => $reference])->assertOk();
    paystackWebhook('transfer.failed', ['reference' => $reference])->assertOk();
    expect(walletOf($this->client))->toBe([5000.0, 25000.0]);
});

it('when old recurring holds are migrated then the held money leaves the balance once', function () {
    $appointment = walletBooking();
    Wallet::where('user_id', $this->client->id)->update(['balance' => 30000]);
    $hold = WalletTransaction::create([
        'wallet_id' => Wallet::where('user_id', $this->client->id)->value('id'), 'user_id' => $this->client->id, 'appointment_id' => $appointment->id,
        'type' => 'escrow_hold', 'amount' => 25000, 'balance_before' => 30000, 'balance_after' => 30000, 'status' => 'completed',
    ]);
    $appointment->update(['escrow_transaction_id' => $hold->id]);
    $migration = require glob(database_path('migrations/*_move_recurring_escrow_holds_out_of_wallet_balances.php'))[0];

    $migration->up();
    $migration->up();

    expect(walletOf($this->client))->toBe([5000.0, 25000.0]);
});
