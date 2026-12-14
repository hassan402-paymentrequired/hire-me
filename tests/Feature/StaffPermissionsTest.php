<?php

use App\Models\BusinessProfile;
use App\Models\ProviderBankAccount;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.payengine.provider' => 'paystack', 'services.paystack.secret_key' => 'sk_test']);

    $this->owner = User::factory()->create(['role' => 'provider', 'is_verified' => true]);
    BusinessProfile::factory()->create(['user_id' => $this->owner->id, 'has_onboarded' => true]);
    Wallet::updateOrCreate(['user_id' => $this->owner->id], ['balance' => 50000]);

    $this->member = function (string $role): User {
        $user = User::factory()->create(['role' => 'provider']);
        $this->membership = TeamMember::create([
            'provider_id' => $this->owner->id,
            'user_id' => $user->id,
            'role' => $role,
            'is_active' => true,
            'invited_by' => $this->owner->id,
            'invited_at' => now(),
            'accepted_at' => now(),
        ]);

        return $user;
    };
});

it('keeps team members away from the owner’s money', function (string $role) {
    Http::fake();
    $this->actingAs(($this->member)($role));

    $this->get(route('wallet.withdraw.index'))->assertRedirect(route('business.dashboard'));
    $this->post(route('wallet.withdraw.recipient'), [
        'account_number' => '0123456789', 'bank_code' => '058', 'account_name' => 'Staff', 'bank_name' => 'GTBank',
    ])->assertRedirect(route('business.dashboard'));
    $this->post(route('wallet.withdraw.create'), [
        'amount' => 50000, 'recipient_code' => 'RCP_staff', 'account_name' => 'Staff', 'bank_name' => 'GTBank',
    ])->assertRedirect(route('business.dashboard'));

    Http::assertNothingSent();
    expect((float) $this->owner->wallet()->first()->balance)->toBe(50000.0)
        ->and(WalletTransaction::where('type', 'withdrawal')->exists())->toBeFalse();
})->with(['staff', 'admin']);

it('stops staff from changing team roles', function () {
    $staff = ($this->member)('staff');

    $this->actingAs($staff)
        ->put(route('business.team.update', $this->membership->id), ['role' => 'admin'])
        ->assertRedirect(route('business.dashboard'));

    expect($this->membership->refresh()->role)->toBe('staff');
});

it('still lets the owner change team roles', function () {
    ($this->member)('staff');

    $this->actingAs($this->owner)->put(route('business.team.update', $this->membership->id), ['role' => 'admin']);

    expect($this->membership->refresh()->role)->toBe('admin');
});

it('only pays out to the owner’s saved bank account', function () {
    Http::fake(['api.paystack.co/transfer' => Http::response(['status' => true, 'data' => ['status' => 'pending', 'transfer_code' => 'TRF_1']])]);
    ProviderBankAccount::create([
        'user_id' => $this->owner->id, 'recipient_code' => 'RCP_saved', 'bank_code' => '058',
        'bank_name' => 'GTBank', 'account_number' => '0123456789', 'account_name' => 'Owner',
    ]);

    $this->actingAs($this->owner)
        ->post(route('wallet.withdraw.create'), ['amount' => 20000, 'recipient_code' => 'RCP_other'])
        ->assertSessionHas('success-toast');

    Http::assertSent(fn ($request) => $request['recipient'] === 'RCP_saved');
    expect((float) $this->owner->wallet()->first()->balance)->toBe(30000.0);
});

it('asks for a bank account before a withdrawal', function () {
    $this->actingAs($this->owner)
        ->post(route('wallet.withdraw.create'), ['amount' => 20000])
        ->assertSessionHas('error-toast');

    expect((float) $this->owner->wallet()->first()->balance)->toBe(50000.0);
});

it('finds team members by part of their name and counts who is waiting to join', function () {
    $staff = ($this->member)('staff');
    $staff->update(['name' => 'Adaeze Okafor']);
    TeamMember::create([
        'provider_id' => $this->owner->id,
        'user_id' => User::factory()->create(['name' => 'Bola Ade'])->id,
        'role' => 'admin',
        'is_active' => true,
        'invited_by' => $this->owner->id,
        'invited_at' => now(),
    ]);

    $this->actingAs($this->owner)
        ->get(route('business.team.index', ['search' => 'daez']))
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->has('teamMembers', 1)
            ->where('teamMembers.0.user.name', 'Adaeze Okafor')
            ->where('stats.total', 2)
            ->where('stats.active', 1)
            ->where('stats.invited', 1)
            ->where('stats.admins', 1)
        );
});
