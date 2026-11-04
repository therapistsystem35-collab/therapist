<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\DTO\AppointmentLinkTarget;
use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Models\AppointmentLinkCode;
use App\Domains\Appointments\Services\AppointmentLinkCodeService;
use App\Domains\Appointments\Support\AppointmentLinkDetails;
use App\Domains\Automation\Support\WhatsAppRecipientNumber;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Therapists\Interface\Support\IClinicLocationLinkResolver;

/**
 * /map/{code}: the clinic's map link (pasted link, else coordinates) as a redirect. Without one,
 * a page with the address and phone.
 */
final class ResolveAppointmentMapLinkAction
{
    public function __construct(
        private readonly AppointmentLinkCodeService $linkCodes,
        private readonly IClinicLocationLinkResolver $clinicLocationLinkResolver,
        private readonly WhatsAppRecipientNumber $recipientNumber,
        private readonly PhoneDisplayFormatter $phoneFormatter,
    ) {}

    public function execute(string $code): AppointmentLinkTarget
    {
        $link = $this->linkCodes->resolve($code, AppointmentLinkPurpose::Map);

        if ($link === null) {
            return AppointmentLinkTarget::notFound();
        }

        return $this->target($link)->forAppointment((int) $link->appointment_schedule_id);
    }

    private function target(AppointmentLinkCode $link): AppointmentLinkTarget
    {
        $url = $this->clinicLocationLinkResolver->patientFacingUrl($link->therapistLocation);

        if ($url !== null && preg_match('#^https?://#i', $url) === 1) {
            return new AppointmentLinkTarget(true, redirectUrl: $url);
        }

        return AppointmentLinkDetails::page($link, $this->recipientNumber, $this->phoneFormatter);
    }
}
