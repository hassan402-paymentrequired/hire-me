<?php

namespace App\Http\Middleware;

use App\Support\Subscriptions\SubscriptionFeature;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $admin = $request->user('admin');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user() ? (function ($user) {
                    $wallet = config('features.online_payments')
                        ? \App\Models\Wallet::where('user_id', $user->id)->first()
                        : null;

                    return [
                        ...$user->toArray(),
                        'business_profile' => $user->businessProfile,
                        'has_provider_setup' => $user->hasProviderSetup(),
                        'has_setup_business_policy' => $user->businessProfile?->has_setup_business_policy ?? false,
                        'subscription' => SubscriptionFeature::enabled() && $user->hasProviderSetup()
                            ? SubscriptionFeature::summaryForProvider($user)
                            : null,
                        'can_access_provider_workspace' => $user->canAccessProviderWorkspace(),
                        'wallet' => config('features.online_payments') && $wallet && $wallet->balance > 0 ? [
                            'balance' => $wallet->balance,
                            'escrow_balance' => $wallet->escrow_balance,
                            'available_balance' => $wallet->available_balance,
                        ] : null,
                    ];
                })($request->user()) : null,
                'vapid_public_key' => $request->user() ? config('webpush.vapid.public_key') : null,
                'admin' => $admin ? [
                    'id' => $admin->id,
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'role' => $admin->role,
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => [
                'success' => $request->session()->get('success-toast'),
                'error' => $request->session()->get('error-toast'),
            ],
            'features' => [
                'subscriptions' => SubscriptionFeature::enabled(),
                'online_payments' => (bool) config('features.online_payments'),
                'job_board' => (bool) config('features.job_board', false),
                'provider_widget' => (bool) config('features.provider_widget', false),
            ],
            'map_enabled' => config('app.map_enabled', true),
        ];
    }
}
