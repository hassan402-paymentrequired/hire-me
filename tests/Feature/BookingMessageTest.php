<?php

use App\Models\Appointment;
use App\Models\BookingMessage;
use App\Models\BusinessProfile;
use App\Models\Service;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\NewBookingMessageNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->provider = User::factory()->create(['role' => 'provider', 'is_verified' => true]);
    BusinessProfile::factory()->create(['user_id' => $this->provider->id, 'has_onboarded' => true]);
    $this->client = User::factory()->create(['role' => 'client']);
    $this->appointment = Appointment::factory()->create([
        'provider_id' => $this->provider->id,
        'client_id' => $this->client->id,
        'service_id' => Service::factory()->create(['provider_id' => $this->provider->id])->id,
        'status' => 'confirmed',
    ]);
    $this->send = fn (User $user, string $body) => $this->actingAs($user)
        ->post(route('bookings.messages.store', $this->appointment), ['body' => $body]);
});

it('lets the client and the business chat on a booking', function () {
    ($this->send)($this->client, 'Is there parking?');
    ($this->send)($this->provider, 'Yes, behind the shop.');

    Notification::assertSentTo($this->provider, NewBookingMessageNotification::class);
    Notification::assertSentTo($this->client, NewBookingMessageNotification::class);

    $this->actingAs($this->client)->get(route('client.bookings.show', $this->appointment->id))
        ->assertInertia(fn (Assert $page) => $page
            ->has('messages', 2)
            ->where('messages.0.body', 'Is there parking?')
            ->where('messages.0.is_mine', true)
            ->where('messages.1.is_mine', false));
    $this->actingAs($this->provider)->get(route('provider.appointments.show', $this->appointment->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('messages.0.is_mine', false)
            ->where('messages.1.is_mine', true));
});

it('lets a team member reply for the business', function () {
    $staff = User::factory()->create(['role' => 'provider']);
    TeamMember::create([
        'provider_id' => $this->provider->id, 'user_id' => $staff->id, 'role' => 'staff', 'is_active' => true,
        'invited_by' => $this->provider->id, 'invited_at' => now(), 'accepted_at' => now(),
    ]);

    ($this->send)($staff, 'See you soon.');

    expect(BookingMessage::sole()->user_id)->toBe($staff->id);
    Notification::assertSentTo($this->client, NewBookingMessageNotification::class);
});

it('keeps other people out of the chat', function () {
    ($this->send)(User::factory()->create(), 'Hello')->assertNotFound();

    expect(BookingMessage::count())->toBe(0);
});

it('rejects empty messages and cancelled bookings', function () {
    ($this->send)($this->client, '  ')->assertSessionHasErrors('body');
    $this->appointment->update(['status' => 'cancelled']);
    ($this->send)($this->client, 'Hello')->assertSessionHas('error-toast');

    expect(BookingMessage::count())->toBe(0);
});

it('does not email for every message in a burst', function () {
    ($this->send)($this->client, 'Hi');
    ($this->send)($this->client, 'One more thing');

    $sent = Notification::sent($this->provider, NewBookingMessageNotification::class);
    expect($sent->map->sendEmail->all())->toBe([true, false])
        ->and($sent->last()->via($this->provider))->not->toContain('mail');
});
