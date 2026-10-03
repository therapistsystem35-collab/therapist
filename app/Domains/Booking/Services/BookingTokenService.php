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

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
