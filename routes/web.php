<?php

use Illuminate\Support\Facades\Route;

Route::get('/team/accept-invite/{link}', [\App\Http\Controllers\Provider\Team\TeamMemberController::class, 'acceptInvite'])->name('business.team.invite.accept');
Route::get('/team/provider-invite', [\App\Http\Controllers\Provider\Team\TeamMemberController::class, 'providerInvite'])->name('business.team.provider-invite');

Route::middleware('guest')->prefix('/auth/google')->group(function () {
    Route::get('/redirect', [\App\Http\Controllers\GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/callback', [\App\Http\Controllers\GoogleAuthController::class, 'callback'])->name('auth.google.callback');
});

Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/robots.txt', [\App\Http\Controllers\SeoController::class, 'robots'])->name('seo.robots');
Route::get('/llms.txt', [\App\Http\Controllers\SeoController::class, 'llms'])->name('seo.llms');

Route::post('/kiro/chat', \App\Http\Controllers\KiroChatController::class)
    ->middleware('throttle:20,1')
    ->name('kiro.chat');

Route::middleware(['provider.setup'])->group(function () {
    Route::get('/', [\App\Http\Controllers\Guest\GuestController::class, 'welcome'])->name('home');
    Route::get('/explore', [\App\Http\Controllers\Guest\GuestController::class, 'explore'])->name('explore.index');
    Route::get('/find-on-map', [\App\Http\Controllers\Guest\GuestController::class, 'findOnMap'])->name('find-on-map');
    Route::get('/provider/{slug}', [\App\Http\Controllers\Client\MarketplaceController::class, 'show'])->name('provider.show');
    Route::get('/provider/{slug}/gallery', [\App\Http\Controllers\Client\MarketplaceController::class, 'gallery'])->name('provider.gallery');

    // Widget embed page (public, no auth required)
    Route::get('/widget/{slug}', [\App\Http\Controllers\Widget\WidgetEmbedController::class, 'embed'])->name('widget.embed');

    // Widget payment callback (opens in new window, not iframe)
    Route::get('/widget/{slug}/payment/callback/{reference}', [\App\Http\Controllers\Widget\WidgetPaymentCallbackController::class, 'callback'])->name('widget.payment.callback');

    // Static pages
    Route::get('/about', [\App\Http\Controllers\Guest\StaticPageController::class, 'about'])->name('about');
    Route::get('/history', [\App\Http\Controllers\Guest\StaticPageController::class, 'history'])->name('history');
    Route::get('/our-team', [\App\Http\Controllers\Guest\StaticPageController::class, 'ourTeam'])->name('our-team');
    Route::get('/faqs', [\App\Http\Controllers\Guest\StaticPageController::class, 'faqs'])->name('faqs');
    Route::get('/contact', [\App\Http\Controllers\SupportController::class, 'contact'])->name('contact');
    Route::post('/contact', [\App\Http\Controllers\SupportController::class, 'submitContact'])->name('contact.submit');
    Route::get('/privacy-policy', [\App\Http\Controllers\Guest\StaticPageController::class, 'privacyPolicy'])->name('privacy-policy');
    Route::get('/terms', [\App\Http\Controllers\Guest\StaticPageController::class, 'termsAndConditions'])->name('terms');
});

// Email verification (OTP) for authenticated but unverified users.
Route::middleware(['auth', 'provider.setup'])->group(function () {
    // Force the Inertia verify screen (Fortify's default may render a Blade view).
    Route::get('/email/verify', function (\Illuminate\Http\Request $request) {
        return \Inertia\Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]);
    })->name('verification.notice');

    // Resend OTP (keeps the Fortify-compatible endpoint for existing frontend route helpers).
    Route::post('/email/verification-notification', [\App\Http\Controllers\EmailVerificationOtpController::class, 'send'])
        ->middleware('throttle:10,1')
        ->name('verification.send');

    Route::post('/email/verify/otp', [\App\Http\Controllers\EmailVerificationOtpController::class, 'verify'])
        ->middleware('throttle:10,1')
        ->name('verification.otp.verify');
});

Route::middleware(['auth', 'verified', 'provider.setup'])->group(function () {

    Route::get('/provider/{slug}/book', [\App\Http\Controllers\Client\MarketplaceController::class, 'booking'])->name('marketplace.booking');
    Route::post('/client-addresses', [\App\Http\Controllers\Client\ClientAddressController::class, 'store'])->name('client-addresses.store');
    Route::patch('/client-addresses/{clientAddress}', [\App\Http\Controllers\Client\ClientAddressController::class, 'update'])->name('client-addresses.update');
    Route::delete('/client-addresses/{clientAddress}', [\App\Http\Controllers\Client\ClientAddressController::class, 'destroy'])->name('client-addresses.destroy');
    Route::get('/appointments/slots', [\App\Http\Controllers\Client\AppointmentController::class, 'availableSlots'])->name('slots');
    Route::get('/appointments/slots/week', [\App\Http\Controllers\Client\BookingAvailabilityController::class, 'week'])->name('slots.week');
    Route::get('/appointments/next-available', [\App\Http\Controllers\Client\BookingAvailabilityController::class, 'nextAvailable'])->name('slots.next-available');
    Route::post('/promo-codes/check', [\App\Http\Controllers\Client\PromoCodeController::class, 'check'])->middleware('throttle:20,1')->name('promo-codes.check');
    Route::post('/booking-waitlist', [\App\Http\Controllers\Client\BookingWaitlistController::class, 'store'])->name('booking-waitlist.store');
    // Become a Provider (available to all authenticated users)
    Route::get('/become-provider', [\App\Http\Controllers\Provider\BecomeProviderController::class, 'index'])->name('become-provider');
    Route::post('/become-provider', [\App\Http\Controllers\Provider\BecomeProviderController::class, 'store'])->name('become-provider.store');

    // Provider Onboarding (available to all authenticated users, no provider setup required)
    Route::prefix('onboarding')->name('onboarding.')->middleware(\App\Http\Middleware\EnsureOnboardingComplete::class)->group(function () {
        Route::get('/', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'index'])->name('index');
        Route::get('/business-profile', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'businessProfile'])->name('business-profile');
        Route::post('/business-profile', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'storeBusinessProfile'])->name('business-profile.store');
        Route::get('/work-hours', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'workHours'])->name('work-hours');
        Route::post('/work-hours', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'storeWorkHours'])->name('work-hours.store');
        Route::get('/services', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'services'])->name('services');
        Route::post('/services/categories', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'storeServiceCategory'])->name('services.categories.store');
        Route::post('/services', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'storeServices'])->name('services.store');
        Route::get('/verification', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'verification'])->name('verification');
        Route::post('/verification', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'storeVerification'])->name('verification.store');
        Route::get('/success', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'success'])->name('success');
        Route::post('/skip/{stage}', [\App\Http\Controllers\Provider\Onboarding\OnboardingController::class, 'skip'])->name('skip');
    });

    Route::middleware('provider')->group(function () {

        // Provider Business Management
        Route::prefix('business')->name('business.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Provider\Dashboard\DashboardController::class, 'dashboard'])->name('dashboard');
            Route::get('/gallery', [\App\Http\Controllers\Provider\Business\GalleryController::class, 'index'])->name('gallery.index');
            Route::post('/gallery', [\App\Http\Controllers\Provider\Business\GalleryController::class, 'store'])->name('gallery.store');
            Route::delete('/gallery/{id}', [\App\Http\Controllers\Provider\Business\GalleryController::class, 'destroy'])->name('gallery.destroy');
            // Hours & Config
            Route::get('/hours', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'businessHours'])->name('hours');
            Route::post('/hours', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'updateBusinessHours'])->name('hours.update');
            Route::get('/hours/holidays', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'businessHoursHolidays'])->name('hours.holidays');
            Route::post('/hours/holidays', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'updateBusinessHourHolidays'])->name('hours.holidays.update');

            // Services
            Route::get('/services', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'services'])->name('services');
            Route::post('/services/categories', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'storeServiceCategory'])->name('services.categories.store');
            Route::put('/services/categories/{id}', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'updateServiceCategory'])->name('services.categories.update');
            Route::delete('/services/categories/{id}', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'destroyServiceCategory'])->name('services.categories.destroy');
            Route::post('/services', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'storeService'])->name('services.store');
            Route::put('/services/{id}', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'updateService'])->name('services.update');
            Route::delete('/services/{id}', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'destroyService'])->name('services.destroy');
            Route::post('/services/{id}/toggle', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'toggleServiceStatus'])->name('services.toggle');

            Route::get('/analytics', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'analytics'])->name('analytics');
            Route::get('/qr-poster', \App\Http\Controllers\Provider\Business\BookingPosterController::class)->name('qr-poster');
            Route::get('/billing', [\App\Http\Controllers\Provider\Billing\SubscriptionBillingController::class, 'index'])->name('billing');
            Route::post('/billing/subscribe', [\App\Http\Controllers\Provider\Billing\SubscriptionBillingController::class, 'subscribe'])->name('billing.subscribe');
            Route::get('/billing/callback', [\App\Http\Controllers\Provider\Billing\SubscriptionBillingController::class, 'callback'])->name('billing.callback');
            // Personal account settings shown inside the provider workspace
            Route::redirect('/account', '/business/account/profile')->name('account');
            Route::get('/account/profile', [\App\Http\Controllers\Settings\ProfileController::class, 'edit'])->name('account.profile');
            Route::get('/account/password', [\App\Http\Controllers\Settings\PasswordController::class, 'edit'])->name('account.password');
            Route::get('/account/two-factor', [\App\Http\Controllers\Settings\TwoFactorAuthenticationController::class, 'show'])->name('account.two-factor');
            Route::get('/settings', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'settings'])->name('settings');
            Route::get('/settings/advanced', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'settingsAdvanced'])->name('settings.advanced');
            Route::redirect('/settings/location', '/business/settings')->name('settings.location');
            Route::redirect('/settings/appearance', '/business/settings')->name('settings.appearance');
            Route::post('/settings', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'updateGeneralSettings'])->name('settings.update');
            Route::post('/settings/advanced', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'updateAdvancedSettings'])->name('settings.advanced.update');
            Route::post('/promo-codes', [\App\Http\Controllers\Provider\Business\PromoCodeController::class, 'store'])->name('promo-codes.store');
            Route::patch('/promo-codes/{id}', [\App\Http\Controllers\Provider\Business\PromoCodeController::class, 'update'])->name('promo-codes.update');
            Route::delete('/promo-codes/{id}', [\App\Http\Controllers\Provider\Business\PromoCodeController::class, 'destroy'])->name('promo-codes.destroy');

            // Integration (Widget)
            Route::get('/integration', [\App\Http\Controllers\Provider\Integration\IntegrationController::class, 'index'])->name('integration.index');
            Route::post('/widget/settings', [\App\Http\Controllers\Provider\Widget\WidgetSettingsController::class, 'update'])->name('widget.settings.update');

            // Team Management
            Route::prefix('team')->name('team.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Provider\Team\TeamMemberController::class, 'index'])->name('index');
                Route::get('/create', [\App\Http\Controllers\Provider\Team\TeamMemberController::class, 'create'])->name('create');
                Route::post('/', [\App\Http\Controllers\Provider\Team\TeamMemberController::class, 'store'])->middleware('provider.owner')->name('store');
                Route::post('/invite', [\App\Http\Controllers\Provider\Team\TeamMemberController::class, 'inviteUser'])->middleware('provider.owner')->name('invite');
                Route::put('/{id}', [\App\Http\Controllers\Provider\Team\TeamMemberController::class, 'update'])->middleware('provider.owner')->name('update');
                Route::delete('/{id}', [\App\Http\Controllers\Provider\Team\TeamMemberController::class, 'destroy'])->middleware('provider.owner')->name('destroy');
                Route::get('/members/list', [\App\Http\Controllers\Provider\Team\TeamMemberController::class, 'getTeamMembers'])->name('members.list');
            });
        });

        Route::prefix('schedule')->group(function () {
            Route::get('/calendar', [App\Http\Controllers\Provider\Schedule\ScheduleController::class, 'calendar'])->name('schedule.calendar.index');
            Route::get('/calender', fn (\Illuminate\Http\Request $request) => redirect()->route('schedule.calendar.index', $request->query(), 301));
            Route::get('/appointments', [App\Http\Controllers\Provider\Schedule\ScheduleController::class, 'appointments'])->name('schedule.appointments.index');
        });

        // Provider Appointment Management
        Route::prefix('provider/appointments')->name('provider.appointments.')->group(function () {
            Route::post('/{id}/confirm', [\App\Http\Controllers\Provider\Schedule\ScheduleController::class, 'confirmAppointment'])->name('confirm');
            Route::post('/{id}/cancel', [\App\Http\Controllers\Provider\Schedule\ScheduleController::class, 'cancelAppointment'])->name('cancel');
            Route::post('/{id}/complete', [\App\Http\Controllers\Provider\Schedule\ScheduleController::class, 'completeAppointment'])->name('complete');
            Route::post('/{id}/report', [\App\Http\Controllers\Provider\Schedule\ScheduleController::class, 'reportClient'])->name('report');
            Route::get('/{id}', [\App\Http\Controllers\Provider\Schedule\ScheduleController::class, 'showAppointment'])->name('show');
        });
    });

    // Client Appointments
    Route::prefix('appointments')->name('appointments.')->group(function () {
        Route::post('/', [\App\Http\Controllers\Client\AppointmentController::class, 'store'])->name('store');
        Route::get('/checkout/callback', [\App\Http\Controllers\Client\AppointmentController::class, 'checkoutCallback'])->name('checkout.callback');
        Route::put('/{id}', [\App\Http\Controllers\Client\AppointmentController::class, 'update'])->name('update');
        Route::post('/{id}/cancel-remaining-recurrences', [\App\Http\Controllers\Client\AppointmentController::class, 'cancelRemainingRecurrences'])->name('cancel-remaining');
        Route::post('/{id}/pay', [\App\Http\Controllers\Client\AppointmentController::class, 'pay'])->name('pay');
        Route::post('/{id}/cancel', [\App\Http\Controllers\Client\AppointmentController::class, 'cancel'])->name('cancel');
        Route::post('/{id}/complete', [\App\Http\Controllers\Client\AppointmentController::class, 'complete'])->name('complete');
        Route::get('/{id}/edit', [\App\Http\Controllers\Client\AppointmentController::class, 'edit'])->name('edit');
        Route::get('/{id}/reschedule', [\App\Http\Controllers\Client\AppointmentController::class, 'reschedule'])->name('reschedule');
        Route::post('/{id}/report', [\App\Http\Controllers\Client\AppointmentController::class, 'report'])->name('report');
    });

    // Client Bookings
    Route::prefix('my-bookings')->name('client.bookings.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Client\AppointmentController::class, 'index'])->name('index');
        Route::get('/{id}', [\App\Http\Controllers\Client\AppointmentController::class, 'show'])->name('show');
        Route::get('/{id}/booked', [\App\Http\Controllers\Client\BookingConfirmationController::class, 'show'])->name('booked');
        Route::get('/{id}/calendar.ics', [\App\Http\Controllers\Client\BookingConfirmationController::class, 'calendar'])->name('calendar');
    });

    // Chat between the client and the business on a booking
    Route::post('/bookings/{appointment}/messages', [\App\Http\Controllers\BookingMessageController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('bookings.messages.store');

    // Web Push: store/remove browser push subscription
    Route::prefix('push-subscription')->name('push-subscription.')->group(function () {
        Route::post('/', [\App\Http\Controllers\PushSubscriptionController::class, 'store'])->name('store');
        Route::delete('/', [\App\Http\Controllers\PushSubscriptionController::class, 'destroy'])->name('destroy');
    });

    // In-app notifications (JSON API for notification bell)
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [\App\Http\Controllers\NotificationController::class, 'index'])->name('index');
        Route::post('/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead'])->name('read-all');
        Route::post('/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('read');
    });

    // Client Wallet
    Route::prefix('wallet')->name('wallet.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Client\WalletController::class, 'index'])->name('index');
        Route::get('/payengine/setup', [\App\Http\Controllers\Client\PayEngineWalletController::class, 'edit'])->name('payengine.setup');
        Route::post('/payengine/setup', [\App\Http\Controllers\Client\PayEngineWalletController::class, 'store'])->middleware('throttle:5,1')->name('payengine.setup.store');
        // Client withdrawal routes - use different paths to avoid collision with provider routes
        Route::post('/client/withdraw/recipient', [\App\Http\Controllers\Client\WalletController::class, 'createRecipient'])->name('client.withdraw.recipient');
        Route::post('/client/withdraw', [\App\Http\Controllers\Client\WalletController::class, 'withdraw'])->name('client.withdraw');
    });

    // Provider Withdrawals
    Route::middleware(['provider', 'provider.owner'])->group(function () {
        Route::prefix('wallet/withdraw')->name('wallet.withdraw.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Provider\WithdrawalController::class, 'index'])->name('index');
            Route::post('/recipient', [\App\Http\Controllers\Provider\WithdrawalController::class, 'createRecipient'])->name('recipient');
            Route::post('/', [\App\Http\Controllers\Provider\WithdrawalController::class, 'withdraw'])->name('create');
        });
    });

    // Job board: parked for a later release. To bring it back, uncomment these routes, remove the
    // `pages/*/jobs` exclusions in resources/js/app.tsx and ssr.tsx, and set FEATURE_JOB_BOARD=true.
    // Route::prefix('jobs')->name('jobs.')->group(function () {
    //     Route::get('/', [\App\Http\Controllers\JobPostController::class, 'clientIndex'])->name('index');
    //     Route::get('/post', [\App\Http\Controllers\JobPostController::class, 'create'])->name('post');
    //     Route::post('/', [\App\Http\Controllers\JobPostController::class, 'store'])->name('store');
    //     Route::post('/bids/{bid}/accept', [\App\Http\Controllers\JobBidController::class, 'accept'])->name('bids.accept');
    // });

    Route::middleware('provider')->group(function () {
        // Job board (provider side), parked with the routes above
        // Route::get('/job-board', [\App\Http\Controllers\JobPostController::class, 'providerBoard'])->name('jobs.board');
        // Route::post('/jobs/{jobPost}/bid', [\App\Http\Controllers\JobBidController::class, 'store'])->name('jobs.bid');

        // Provider Verification
        Route::post('/verification/submit', [\App\Http\Controllers\Provider\VerificationController::class, 'store'])->name('verification.submit');
    });

    Route::get('/favourites', [\App\Http\Controllers\Client\FavouriteController::class, 'index'])->name('favourites.index');
    Route::post('/mark-as-favourite', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'markFavourites'])->name('favourite.update');
    Route::get('/service/favourite', [\App\Http\Controllers\Provider\Business\BusinessController::class, 'getUserFav'])->name('favourite.index');

    // Reviews
    Route::post('/reviews', [\App\Http\Controllers\Guest\ReviewController::class, 'store'])->name('reviews.store');

    Route::get('/support', [\App\Http\Controllers\SupportController::class, 'helpCenter'])->name('support.index');
    Route::post('/support', [\App\Http\Controllers\SupportController::class, 'submitHelpCenter'])->name('support.store');
});

// Widget API (public endpoints)
Route::prefix('api/widget')->name('api.widget.')->group(function () {
    Route::get('/{slug}/info', [\App\Http\Controllers\Api\WidgetController::class, 'info'])->name('info');
    Route::get('/{slug}/availability', [\App\Http\Controllers\Api\WidgetController::class, 'availability'])->name('availability');
    Route::post('/{slug}/check-wallet', [\App\Http\Controllers\Api\WidgetController::class, 'checkWallet'])->name('check-wallet');
    Route::post('/{slug}/initialize-payment', [\App\Http\Controllers\Api\WidgetController::class, 'initializePayment'])->name('initialize-payment');
    Route::post('/{slug}/book', [\App\Http\Controllers\Api\WidgetController::class, 'book'])->name('book');
});

// Paystack Webhook (no auth required)
Route::post('/paystack/webhook', [\App\Http\Controllers\PaystackWebhookController::class, 'handleWebhook'])->name('paystack.webhook');
Route::get('/paystack/callback', [\App\Http\Controllers\PaystackWebhookController::class, 'handleCallback'])->name('paystack.callback');
Route::post('/payengine/webhook/{token}', [\App\Http\Controllers\PayEngineWebhookController::class, 'handle'])->name('payengine.webhook');
Route::get('/notification/{token}', [\App\Http\Controllers\PaystackWebhookController::class, 'handleCallback'])->name('unsubscribe');

require __DIR__.'/settings.php';
