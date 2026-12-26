<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\ManageChangeResult;
use App\Domains\Booking\Presentation\BookingPortalCopy;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * The toast after cancelling or changing a booking from the account. `retry` (change only): the old time
 * was kept and the patient should pick another one.
 */
final class BookingToastData extends Data
{
    public function __construct(
        public string $title,
        public BookingToastStatus $status,
        public bool $retry = false,
    ) {}

    public static function forCancel(?ManageCancelResult $result): self
    {
        $toast = BookingPortalCopy::cancelToast($result);

        return new self(title: $toast['title'], status: BookingToastStatus::from($toast['status']));
    }

    public static function forChange(ManageChangeResult $result): self
    {
        $toast = BookingPortalCopy::changeToast($result);

        return new self(title: $toast['title'], status: BookingToastStatus::from($toast['status']), retry: $toast['retry']);
    }

    /** An outcome, never a created resource: 200 like every answer of this API (laravel-data answers a POST 201). */
    protected function calculateResponseStatus(Request $request): int
    {
        return 200;
    }
}
