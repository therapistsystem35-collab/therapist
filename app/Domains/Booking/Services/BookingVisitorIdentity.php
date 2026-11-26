<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Interface\Services\IBookingVisitorIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;

/**
 * The visitor cookie `tl_bv` (32 random hex characters, 30 days, only under /book) and the two hashes
 * made from it. Both are HMAC-SHA256 under booking.stats.salt, so nothing stored can be turned back into
 * an IP, a user agent or the cookie value.
 */
final class BookingVisitorIdentity implements IBookingVisitorIdentity
{
    public function __construct(private readonly AppointmentClock $clock) {}

    public function forVisit(Request $request, int $therapistId): ?array
    {
        $salt = $this->salt($request);

        if ($salt === null) {
            return null;
        }

        $id = $this->cookieId($request);

        if ($id !== null) {
            return ['visitor_hash' => $this->hmac($id, $salt), 'fallback_hash' => null, 'new_visitor_id' => null];
        }

        // The first load without the cookie is stored under both hashes: a later load with the cookie
        // matches the first, a later load with cookies blocked again matches the second. The cookie is
        // not queued here: the caller issues it only when this load really created the row.
        $id = bin2hex(random_bytes(16));

        return [
            'visitor_hash' => $this->hmac($id, $salt),
            'fallback_hash' => $this->fallback($request, $therapistId, $salt),
            'new_visitor_id' => $id,
        ];
    }

    public function issueCookie(string $visitorId): void
    {
        $this->queueCookie($visitorId);
    }

    public function forSubmit(Request $request, int $therapistId): ?string
    {
        $salt = $this->salt($request);

        if ($salt === null) {
            return null;
        }

        $id = $this->cookieId($request);

        return $id !== null ? $this->hmac($id, $salt) : $this->fallback($request, $therapistId, $salt);
    }

    private function salt(Request $request): ?string
    {
        $salt = (string) config('booking.stats.salt');

        if ($salt !== '') {
            return $salt;
        }

        if (! $request->attributes->get('booking_stats_salt_warned')) {
            $request->attributes->set('booking_stats_salt_warned', true);
            Log::warning('BOOKING_STATS_SALT is not set: booking link visits are not counted.');
        }

        return null;
    }

    private function cookieId(Request $request): ?string
    {
        $value = $request->cookie((string) config('booking.stats.visitor_cookie'));

        return is_string($value) && preg_match('/^[0-9a-f]{32}$/', $value) === 1 ? $value : null;
    }

    private function fallback(Request $request, int $therapistId, string $salt): string
    {
        $month = $this->clock->nowFor($therapistId)->format('Y-m');

        return $this->hmac(implode('|', [(string) $request->ip(), (string) $request->userAgent(), $therapistId, $month]), $salt);
    }

    private function hmac(string $value, string $salt): string
    {
        return hash_hmac('sha256', $value, $salt);
    }

    private function queueCookie(string $id): void
    {
        Cookie::queue(Cookie::make(
            name: (string) config('booking.stats.visitor_cookie'),
            value: $id,
            minutes: (int) config('booking.stats.visitor_cookie_days') * 1440,
            path: '/book',
            domain: null,
            secure: app()->isProduction(),
            httpOnly: true,
            raw: false,
            sameSite: 'Lax',
        ));
    }
}
