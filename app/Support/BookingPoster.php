<?php

namespace App\Support;

use App\Models\BusinessProfile;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The printable "scan to book" poster a business puts up in its shop.
 */
class BookingPoster
{
    /**
     * Render the poster page for a business.
     */
    public static function render(BusinessProfile $profile, string $backUrl, string $backLabel): Response
    {
        return Inertia::render('provider/business/qr-poster', [
            'poster' => self::propsFor($profile),
            'back' => ['url' => $backUrl, 'label' => $backLabel],
        ]);
    }

    /**
     * @return array{business_name: string, area: string|null, booking_url: string, short_url: string, qr_svg: string}
     */
    public static function propsFor(BusinessProfile $profile): array
    {
        $bookingUrl = route('provider.show', $profile->slug);

        return [
            'business_name' => $profile->business_name,
            'area' => collect([$profile->city, $profile->state])->filter()->unique()->implode(', ') ?: null,
            'booking_url' => $bookingUrl,
            'short_url' => preg_replace('#^https?://(www\.)?#', '', $bookingUrl),
            'qr_svg' => self::qrSvg($bookingUrl),
        ];
    }

    /**
     * A QR code in the brand's forest green. High error correction keeps it scannable when the print is scuffed.
     */
    public static function qrSvg(string $url): string
    {
        $svg = (new Writer(
            new ImageRenderer(
                new RendererStyle(600, 0, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(14, 59, 46))),
                new SvgImageBackEnd
            )
        ))->writeString($url, Encoder::DEFAULT_BYTE_MODE_ENCODING, ErrorCorrectionLevel::H());

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }
}
