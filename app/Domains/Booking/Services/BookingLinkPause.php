<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Interface\IBookingRequestRepository;
use Carbon\CarbonImmutable;

/**
 * The flood pause on one link (spec 15.2, edge 33): while `booking.link_pause_at` live pending requests
 * wait, the link takes no new patient request. It is a fact about the link, never about a phone, so the
 * landing page can say it up front without telling anyone anything about a number. A verified returning
 * patient or a portal booking adds no pending request and is never paused.
 */
final class BookingLinkPause
{
    public function __construct(
        private readonly IBookingRequestRepository $requests,
    ) {}

    public function isPaused(int $therapistId): bool
    {
        return $this->requests->countLivePendingForTherapist($therapistId, CarbonImmutable::now()) >= self::threshold();
    }

    public static function threshold(): int
    {
        return max(1, (int) config('booking.link_pause_at', 30));
    }
}
