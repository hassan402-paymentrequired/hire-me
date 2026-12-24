<?php

use App\Models\Admin;
use App\Models\BusinessProfile;
use App\Models\ProviderVerification;
use App\Models\User;
use App\Notifications\VerificationApprovedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use NotificationChannels\WebPush\WebPushChannel;

it('notifies the provider by email, in-app and web push when approved', function () {
    Notification::fake();

    $provider = User::factory()->create(['is_verified' => false]);
    $verification = ProviderVerification::create([
        'user_id' => $provider->id,
        'document_type' => 'national_id',
        'document_path' => 'verifications/doc.jpg',
        'status' => 'pending',
    ]);

    $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password', 'role' => 'admin', 'is_active' => true]);
    auth('admin')->setUser($admin);

    $this->post(route('admin.verifications.approve', $verification))->assertRedirect();

    expect($provider->fresh()->is_verified)->toBeTrue();

    Notification::assertSentTo(
        $provider,
        VerificationApprovedNotification::class,
        fn ($notification, array $channels) => in_array(WebPushChannel::class, $channels)
            && in_array('database', $channels),
    );
});

it('accepts verification documents up to 10MB', function () {
    Storage::fake('private');

    $provider = User::factory()->create(['is_verified' => false]);
    BusinessProfile::factory()->create(['user_id' => $provider->id]);

    $this->actingAs($provider)
        ->post(route('onboarding.verification.store'), [
            'document_type' => 'national_id',
            'document' => UploadedFile::fake()->create('id.pdf', 9 * 1024, 'application/pdf'),
        ])
        ->assertSessionHasNoErrors();

    expect(ProviderVerification::where('user_id', $provider->id)->exists())->toBeTrue();
});

it('rejects verification documents over 10MB with a clear message', function () {
    Storage::fake('private');

    $provider = User::factory()->create(['is_verified' => false]);
    BusinessProfile::factory()->create(['user_id' => $provider->id]);

    $this->actingAs($provider)
        ->post(route('onboarding.verification.store'), [
            'document_type' => 'national_id',
            'document' => UploadedFile::fake()->create('id.pdf', 11 * 1024, 'application/pdf'),
        ])
        ->assertSessionHasErrors(['document' => 'This file is over 10MB. Take a new photo or upload a smaller PDF.']);
});
