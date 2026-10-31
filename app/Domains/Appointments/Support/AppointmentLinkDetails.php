<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\DTO\AppointmentLinkTarget;
use App\Domains\Appointments\Models\AppointmentLinkCode;
use App\Domains\Automation\Support\WhatsAppRecipientNumber;
use App\Domains\Patients\Support\PhoneDisplayFormatter;

/**
 * The fallback page for both links: clinic name, address and a phone (clinic first, then the
 * therapist). Never an id.
 */
final class AppointmentLinkDetails
{
    public static function page(
        AppointmentLinkCode $link,
        WhatsAppRecipientNumber $recipientNumber,
        PhoneDisplayFormatter $phoneFormatter,
    ): AppointmentLinkTarget {
        $location = $link->therapistLocation;
        $phone = trim((string) ($location?->phone ?? ''));
        $phone = $phone !== '' ? $phone : trim((string) ($link->appointment?->therapist?->phone ?? ''));
        $address = trim((string) ($location?->address ?? ''));
        $name = trim((string) ($location?->name ?? ''));

        return new AppointmentLinkTarget(
            found: true,
            locationName: $name !== '' ? $name : null,
            address: $address !== '' ? $address : null,
            phoneDisplay: $phone !== '' ? $phoneFormatter->format($phone) : null,
            phoneE164: $recipientNumber->toE164($phone),
        );
    }
}
