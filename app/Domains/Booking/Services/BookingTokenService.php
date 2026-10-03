<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

/**
 * The patient's manage link secret (spec 13.2). 48 URL safe characters from
 * random_bytes, shown once, stored only as a sha256 hash.
 */
final class BookingTokenService
{
    private const int BYTES = 36;

    public function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '=');
    }

    /**
     * The manage link secret of one request, derived from its uuid with an HMAC under the app key
     * (spec 13.2: 40 or more characters, stored only as a hash). Derived rather than random so the
     * confirmation message sent after a therapist accept, or after the patient's browser is gone, can
     * carry the same link the done screen showed, without the secret ever being stored. 48 characters.
     */
    public function forRequest(string $requestUuid): string
    {
        $key = (string) config('app.key');

        if (trim($key) === '') {
            throw new \RuntimeException('APP_KEY is not set, manage links cannot be derived.');
        }

        $raw = hash_hmac('sha384', 'booking-manage-link|'.$requestUuid, $key, true);

        return substr(rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 0, 48);
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
