<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use App\Domains\Booking\DTO\CreateBookingRequestResult;
use App\Domains\Booking\Presentation\BookingPortalCopy;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * POST /api/patient/booking: the outcome the page shows inline (a full slot or a limit is a 200 with `warn`
 * or `error`), which inputs it clears, and the success popup of a booking confirmed at once.
 */
final class BookingOutcomeData extends Data
{
    public function __construct(
        public BookingOutcomeStatus $status,
        public string $message,
        public bool $clearTime,
        public bool $clearConsent,
        public ?BookingSavedData $saved,
    ) {}

    public static function forResult(CreateBookingRequestResult $result): self
    {
        $outcome = BookingPortalCopy::outcome($result);
        $saved = BookingPortalCopy::saved($result);

        return new self(
            status: BookingOutcomeStatus::from($outcome['status']),
            message: $outcome['message'],
            clearTime: $outcome['clearTime'],
            clearConsent: $outcome['clearConsent'],
            saved: $saved === null ? null : new BookingSavedData(...$saved),
        );
    }

    /** An outcome, never a created resource: 200 like every answer of this API (laravel-data answers a POST 201). */
    protected function calculateResponseStatus(Request $request): int
    {
        return 200;
    }
}
