<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * The booking link as a QR code, for the therapist to print or post. PNG for sharing, SVG for print.
 * Built locally, the link never leaves the server.
 */
final class BookingQrCode
{
    /** Pixels per module: a short link gives a PNG of about 330 pixels. */
    private const int PNG_SCALE = 10;

    public static function png(string $url): string
    {
        return self::render($url, QRGdImagePNG::class);
    }

    public static function svg(string $url): string
    {
        return self::render($url, QRMarkupSVG::class);
    }

    /**
     * @param  class-string<QROutputInterface>  $output
     */
    private static function render(string $url, string $output): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::CUSTOM,
            'outputInterface' => $output,
            'outputBase64' => false,
            'scale' => self::PNG_SCALE,
            'quietzoneSize' => 4,
        ])))->render($url);
    }
}
