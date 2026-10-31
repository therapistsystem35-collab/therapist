<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use RuntimeException;

/**
 * The patient's manage link secret (spec 13.2).
 *
 * It is derived from the request uuid with an HMAC under BOOKING_MANAGE_TOKEN_KEY: 48 URL safe
 * characters (288 bits), and only its sha256 hash is stored. Derived rather than random so a message
 * sent after a therapist accept, when the patient's browser is long gone, carries the same link the
 * done screen showed, without the secret ever being stored.
 *
 * The uuid alone opens nothing: the page looks the request up by the hash of the token, and a uuid is
 * not the token. The key is its own secret, never APP_KEY and with no fallback to it. Rotating it
 * changes every token derived afterwards. Links already handed out keep working (their hash is stored),
 * but a message sent after the rotation about an older request carries a link that no longer opens.
 */
final class BookingTokenService
{
    private const int LENGTH = 48;

    public function forRequest(string $requestUuid): string
    {
        $key = (string) config('booking.manage_token_key');

        if (trim($key) === '') {
            throw new RuntimeException('BOOKING_MANAGE_TOKEN_KEY is not set. Set it in .env before using online booking.');
        }

        $raw = hash_hmac('sha384', 'booking-manage-link|'.$requestUuid, $key, true);

        return substr(rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 0, self::LENGTH);
    }

    /**
     * The manage link on a done screen that created nothing: a bot, or an unproven new patient phone that
     * already has a request waiting or reached the created per phone limit (spec 15.4 item 1, edge 55).
     * Same derivation, length and alphabet as a real token, so it costs and looks the same. Its seed is never
     * a request uuid, so its hash matches no request and it opens the page an unknown token opens. Stable
     * per seed, so a second submit of the same booking shows the same link, as a real replay does.
     */
    public function decoy(string $seed): string
    {
        return $this->forRequest('decoy|'.$seed);
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
