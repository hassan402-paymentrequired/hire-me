<?php

return [
    /*
     * Providers pay a monthly plan to take bookings. This is separate from
     * FEATURE_ONLINE_PAYMENTS: plans are paid through Paystack even while
     * clients pay providers at the visit.
     */
    'enabled' => (bool) env('SUBSCRIPTIONS_FEATURE_ENABLED', false),
    'trial_days' => (int) env('SUBSCRIPTIONS_TRIAL_DAYS', 30),
    'reminder_days_before_end' => (int) env('SUBSCRIPTIONS_REMINDER_DAYS_BEFORE_END', 3),
];
