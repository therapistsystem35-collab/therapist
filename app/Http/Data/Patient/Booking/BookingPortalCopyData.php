<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use App\Domains\Booking\Presentation\BookingPortalCopy;
use Spatie\LaravelData\Data;

/** The page copy of "Book appointment" (BookingPortalCopy::labels). */
final class BookingPortalCopyData extends Data
{
    public function __construct(
        public string $title,
        public string $home,
        public string $back,
        public string $noneTitle,
        public string $noneLead,
        public string $heading,
        public string $therapist,
        public string $with,
        public string $who,
        public string $fileNumber,
        public string $location,
        public string $at,
        public string $day,
        public string $noDays,
        public string $pickDay,
        public string $lengthZone,
        public string $consent,
        public string $confirm,
        public string $bookingsTitle,
        public string $forName,
        public string $startsSoon,
        public string $cancelRequest,
        public string $cancelRequestConfirm,
        public string $cancelAppointment,
        public string $cancelAppointmentConfirm,
        public string $savedTitle,
        public string $savedLink,
        public string $savedCopy,
        public string $savedCopied,
        public string $savedWhatsApp,
        public string $savedDone,
    ) {}

    public static function forPortal(bool $paused): self
    {
        return new self(...array_map('strval', BookingPortalCopy::labels($paused)));
    }
}
