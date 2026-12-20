<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\Presentation\BookingHeaderData;

/**
 * A screen with nothing about any therapist or booking, only the empty header: an unknown or reset
 * link, an unknown or expired manage link, and the manage rate limit.
 */
final class BareScreen
{
    public function __construct(private readonly BookingHeaderData $headers) {}

    /**
     * @return array{header: array<string, mixed>}
     */
    public function present(): array
    {
        return ['header' => $this->headers->auto(null)];
    }
}
