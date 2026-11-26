<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Interface\IBookingLinkVisitorRepository;
use App\Domains\Booking\Interface\Services\IBookingVisitorIdentity;
use App\Domains\Booking\Support\BookingSource;
use Illuminate\Http\Request;

/**
 * Counts a person once per practice month when they open the start page of a booking link. Page loads that
 * are not a person (HEAD, prefetch, preview, bots, the owner) are skipped. The decision to count is one
 * insert that ignores a conflict, never a read followed by a write.
 */
final class BookingVisitCounter
{
    public function __construct(
        private readonly IBookingVisitorIdentity $identity,
        private readonly IBookingLinkVisitorRepository $visitors,
        private readonly AppointmentClock $clock,
    ) {}

    public function record(Request $request, int $therapistId): void
    {
        if (! $this->isCountable($request, $therapistId)) {
            return;
        }

        $hashes = $this->identity->forVisit($request, $therapistId);

        if ($hashes === null) {
            return;
        }

        $now = $this->clock->nowFor($therapistId);
        $month = $now->startOfMonth()->toDateString();
        $src = BookingSource::fromQuery($request->query('src'));

        $inserted = $this->visitors->insertIfNew($therapistId, $month, $hashes['visitor_hash'], $hashes['fallback_hash'], $src, $now);

        if ($inserted === 1 && $hashes['new_visitor_id'] !== null) {
            $this->identity->issueCookie($hashes['new_visitor_id']);
        }

        if ($inserted === 0) {
            $this->visitors->touch($therapistId, $month, $hashes['visitor_hash'], $hashes['fallback_hash'], $now);
        }
    }

    private function isCountable(Request $request, int $therapistId): bool
    {
        if (! $request->isMethod('GET') || $request->query('preview') === '1') {
            return false;
        }

        foreach (['Purpose', 'Sec-Purpose', 'X-Purpose'] as $header) {
            if (stripos((string) $request->headers->get($header), 'prefetch') !== false) {
                return false;
            }
        }

        $user = $request->user();

        if ($user !== null && (int) $user->getAuthIdentifier() === $therapistId) {
            return false;
        }

        return ! BookingSource::isBot($request->userAgent());
    }
}
