<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * Where a visit to the booking link came from (v1.8): whatsapp, instagram, qr or direct. Read from
 * `?src=` on the link the therapist shares (the WhatsApp and Instagram share links and the QR code add
 * it). Anything else, or nothing, is `direct`. A short fixed list on purpose: the value is stored and
 * counted, so a free text field would let anyone fill the table.
 *
 * Also tells an obvious bot from a person by its user agent, so link previews and crawlers do not
 * count as visits.
 */
final class BookingSource
{
    public const string WHATSAPP = 'whatsapp';

    public const string INSTAGRAM = 'instagram';

    public const string QR = 'qr';

    public const string DIRECT = 'direct';

    /** @var list<string> */
    public const array ALL = [self::WHATSAPP, self::INSTAGRAM, self::QR, self::DIRECT];

    /**
     * Link preview fetchers, search and social crawlers, scripted clients and monitors. Not a security
     * check, only a way to keep the monthly line honest: a person who looks like a bot is simply not
     * counted. A missing user agent counts as a bot.
     */
    private const string BOT_PATTERN = '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp\/|preview|headless|lighthouse|pingdom|uptime|monitor|curl\/|wget|python-requests|httpclient|okhttp|go-http-client|java\/|libwww|scrapy|postman/i';

    /**
     * One of ALL. Case insensitive, so `?src=QR` still counts.
     */
    public static function fromQuery(mixed $value): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return in_array($value, self::ALL, true) ? $value : self::DIRECT;
    }

    public static function isBot(?string $userAgent): bool
    {
        $agent = trim((string) $userAgent);

        return $agent === '' || preg_match(self::BOT_PATTERN, $agent) === 1;
    }
}
