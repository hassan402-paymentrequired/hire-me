<?php

use App\Models\Appointment;
use App\Models\User;
use App\Notifications\AppointmentCancelledNotification;
use App\Notifications\AppointmentConfirmedNotification;
use App\Services\DemoShopService;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\WebPushChannel;

beforeEach(function () {
    $this->travelTo(now()->setTime(12, 0));
    Notification::fake();
    $this->seed(CategorySeeder::class);
    app(DemoShopService::class)->reset();
    $this->owner = User::firstWhere('email', DemoShopService::OWNER_EMAIL);
    $this->client = User::firstWhere('email', DemoShopService::CLIENT_EMAIL);
});

it('tells each side what happened, in words meant for them', function () {
    $booking = Appointment::where('client_id', $this->client->id)->where('status', 'pending')->sole();

    $this->actingAs($this->owner)->post(route('provider.appointments.confirm', $booking->id));
    Notification::assertSentTo($this->client, AppointmentConfirmedNotification::class, function ($notification, array $channels) {
        $data = $notification->toArray($this->client);

        return in_array(WebPushChannel::class, $channels, true)
            && $data['title'] === 'Your booking is confirmed'
            && str_contains($data['message'], 'Glow House (Demo) accepted your Gel manicure booking');
    });

    $this->actingAs($this->client)->post(route('appointments.cancel', $booking->id), ['reason' => 'Travelling'])->assertSessionHas('success-toast');
    Notification::assertSentTo($this->owner, AppointmentCancelledNotification::class, function ($notification) use ($booking) {
        $data = $notification->toArray($this->owner);

        return str_contains($data['message'], 'Tolu Adebayo cancelled the Gel manicure booking')
            && $data['action_url'] === '/provider/appointments/'.$booking->id
            && str_contains((string) $notification->toMail($this->owner)->render(), 'Sade Williams');
    });
});
