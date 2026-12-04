<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Feature flags (v1 vs v2 surfaces)
    |--------------------------------------------------------------------------
    |
    | Job board and provider widget are implemented but intentionally disabled
    | for v1 to keep the launch focused on marketplace appointment booking.
    |
    */

    'job_board' => (bool) env('FEATURE_JOB_BOARD', false),

    /*
    | Turn this off while no payment company has approved the account. Every booking
    | then becomes "pay in person", whatever the provider chose in their settings.
    */
    'online_payments' => (bool) env('FEATURE_ONLINE_PAYMENTS', true),

    'provider_widget' => (bool) env('FEATURE_PROVIDER_WIDGET', false),
];
