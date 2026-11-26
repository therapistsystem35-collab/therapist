<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Illuminate\Http\Request;

/**
 * Where a visit to the booking link came from: instagram, facebook, whatsapp, qr or direct. The link is
 * always the plain one, so the source is detected on the first counted visit (see detect()). A valid
 * `?src=` on an old shared link still wins. A short fixed list on purpose: the value is stored and
 * counted, so a free text field would let anyone fill the table.
 *
 * Stored values (ALL) are not the display buckets: whatsapp and qr are shown as direct (DISPLAY).
 *
 * Also tells an obvious bot from a person by its user agent, so link previews and crawlers do not
 * count as visits.
 */
final class BookingSource
{
    public const string WHATSAPP = 'whatsapp';

    public const string INSTAGRAM = 'instagram';

    public const string FACEBOOK = 'facebook';

    public const string QR = 'qr';

    public const string DIRECT = 'direct';

    /** @var list<string> */
    public const array ALL = [self::WHATSAPP, self::INSTAGRAM, self::FACEBOOK, self::QR, self::DIRECT];

    /** The buckets shown to the therapist, in order. whatsapp and qr (legacy rows, old links) fold into direct. */
    public const array DISPLAY = [self::INSTAGRAM, self::FACEBOOK, self::DIRECT];

    private const array FACEBOOK_HOSTS = ['facebook.com', 'm.facebook.com', 'l.facebook.com', 'lm.facebook.com', 'l.messenger.com'];

    private const array INSTAGRAM_HOSTS = ['instagram.com', 'l.instagram.com'];

    private const array WHATSAPP_HOSTS = ['wa.me', 'whatsapp.com', 'web.whatsapp.com'];

    /**
     * One of ALL. Case insensitive, so `?src=QR` still counts.
     */
    public static function fromQuery(mixed $value): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return in_array($value, self::ALL, true) ? $value : self::DIRECT;
    }

    /**
     * The display bucket a stored source is counted in.
     */
    public static function bucket(string $stored): string
    {
        return match ($stored) {
            self::INSTAGRAM => self::INSTAGRAM,
            self::FACEBOOK => self::FACEBOOK,
            default => self::DIRECT,
        };
    }

    /**
     * The source of a visit, first match wins: a valid `?src=`, the Instagram user agent, a Facebook user
     * agent or referrer, an Instagram referrer, a WhatsApp referrer, else direct.
     */
    public static function detect(Request $request): string
    {
        $value = $request->query('src');
        $value = is_string($value) ? strtolower(trim($value)) : '';

        if (in_array($value, self::ALL, true)) {
            return $value;
        }

        $agent = (string) $request->userAgent();
        $host = self::referrerHost($request->headers->get('referer'));

        return match (true) {
            str_contains($agent, 'Instagram') => self::INSTAGRAM,
            preg_match('/FBAN|FBAV|FB_IAB/', $agent) === 1, in_array($host, self::FACEBOOK_HOSTS, true) => self::FACEBOOK,
            in_array($host, self::INSTAGRAM_HOSTS, true) => self::INSTAGRAM,
            in_array($host, self::WHATSAPP_HOSTS, true) => self::WHATSAPP,
            default => self::DIRECT,
        };
    }

    private static function referrerHost(?string $referrer): string
    {
        $host = parse_url(trim((string) $referrer), PHP_URL_HOST);

        if (! is_string($host)) {
            return '';
        }

        $host = strtolower($host);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    public static function isBot(?string $userAgent): bool
    {
        $agent = trim((string) $userAgent);

        if ($agent === '') {
            return true;
        }

        // Link preview fetchers, search and social crawlers, scripted clients and monitors (config
        // booking.stats). Not a security check, only a way to keep the counts honest.
        foreach ((array) config('booking.stats.bot_user_agents') as $fragment) {
            if (preg_match('~'.str_replace('~', '\~', (string) $fragment).'~i', $agent) === 1) {
                return true;
            }
        }

        return preg_match((string) config('booking.stats.bot_pattern'), $agent) === 1;
    }
}
