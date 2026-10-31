<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Automation\Support\WhatsAppVariableSanitizer;

/**
 * WhatsApp and Call links that open the user's own apps (spec 10.7, 13.4). Nothing is sent by
 * TheraLink. A number that is not E.164 gives no link.
 */
final class BookingContactLinks
{
    /** Longest prefilled text, after sanitizing. */
    private const int TEXT_MAX_LENGTH = 500;

    public static function whatsApp(?string $e164, ?string $text = null): ?string
    {
        $digits = self::digits($e164);

        if ($digits === null) {
            return null;
        }

        // One line, cleaned and capped like a WhatsApp template variable (spec 12.1.5). Nothing when empty.
        $text = app(WhatsAppVariableSanitizer::class)->sanitize(['text' => (string) $text], ['text' => ''], self::TEXT_MAX_LENGTH)['text'];

        return 'https://wa.me/'.$digits.($text !== '' ? '?text='.rawurlencode($text) : '');
    }

    public static function tel(?string $e164): ?string
    {
        $digits = self::digits($e164);

        return $digits !== null ? 'tel:+'.$digits : null;
    }

    private static function digits(?string $e164): ?string
    {
        $phone = trim((string) $e164);

        if (preg_match('/^\+?[1-9]\d{6,14}$/', preg_replace('/[\s\-().]/', '', $phone) ?? '') !== 1) {
            return null;
        }

        return ltrim((string) preg_replace('/\D/', '', $phone), '0');
    }
}
