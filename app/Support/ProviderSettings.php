<?php

namespace App\Support;

use App\Models\BusinessProfile;

class ProviderSettings
{
    public static function defaults(): array
    {
        return config('provider_settings.defaults', []);
    }

    public static function resolve(?array $settings): array
    {
        return self::sanitize(array_merge(self::defaults(), $settings ?? []));
    }

    public static function sanitize(?array $settings): array
    {
        $settings = array_merge(self::defaults(), $settings ?? []);

        foreach ([
            'allowSameDay',
            'autoConfirm',
            'allowOffHoursRequests',
            'accept_online_payment',
            'accept_offline_booking',
            'offers_home_service',
        ] as $key) {
            $settings[$key] = filter_var($settings[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        foreach ([
            'minNotice',
            'maxDaily',
            'max_bookings_per_week',
            'max_bookings_per_month',
        ] as $key) {
            $value = $settings[$key] ?? null;
            $settings[$key] = ($value === '' || $value === null) ? null : (string) $value;
        }

        $homeServiceFee = $settings['home_service_fee'] ?? null;
        $settings['home_service_fee'] = is_numeric($homeServiceFee) && (float) $homeServiceFee > 0
            ? round((float) $homeServiceFee, 2)
            : null;

        unset($settings['auto_release_payment']);

        $settings['bufferTime'] = (string) ($settings['bufferTime'] ?? '0');
        $settings['advanceBooking'] = (string) ($settings['advanceBooking'] ?? '30');
        $settings['billing_model'] = in_array($settings['billing_model'] ?? 'commission', ['commission', 'subscription'], true)
            ? $settings['billing_model']
            : 'commission';

        if (! $settings['accept_online_payment'] && ! $settings['accept_offline_booking']) {
            $settings['accept_online_payment'] = true;
        }

        $mode = $settings['service_delivery_mode'] ?? null;
        if (! in_array($mode, ServiceDeliveryMode::allowed(), true)) {
            unset($settings['service_delivery_mode']);
        }

        return ServiceDeliveryMode::sync($settings);
    }

    /**
     * Settings as they apply to a booking right now. Never save these: when online payments are
     * switched off for the whole site, the provider's own choice has to survive.
     */
    public static function forBooking(?array $settings): array
    {
        $settings = self::resolve($settings);

        if (! config('features.online_payments')) {
            $settings['accept_online_payment'] = false;
            $settings['accept_offline_booking'] = true;
        }

        return $settings;
    }

    public static function ensurePersisted(BusinessProfile $profile): void
    {
        $resolved = self::resolve($profile->settings);

        if (($profile->settings ?? []) !== $resolved) {
            $profile->forceFill(['settings' => $resolved])->saveQuietly();
        }
    }
}
