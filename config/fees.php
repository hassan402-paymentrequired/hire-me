<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Platform Fees
    |--------------------------------------------------------------------------
    |
    | Keep fee logic configurable so we can change it without code deployments.
    | Percent values are stored as whole percentages (e.g. 10 = 10%).
    |
    */

    'booking_fee_percent' => (float) env('PLATFORM_BOOKING_FEE_PERCENT', 10),

    // How long after a visit the client has to confirm or report it before the provider is paid.
    'payout_hold_hours' => (int) env('PLATFORM_PAYOUT_HOLD_HOURS', 24),
];
