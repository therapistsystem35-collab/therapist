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

/**
 * /contact/{code}: a WhatsApp chat with the therapist, else with the clinic phone, else a page
 * with the clinic phone and address. A clinic landline cannot take a chat, which is why the
 * therapist comes first here while the message text shows the clinic phone first.
 */
final class ResolveAppointmentContactLinkAction
{
    public function __construct(
        private readonly AppointmentLinkCodeService $linkCodes,
        private readonly WhatsAppRecipientNumber $recipientNumber,
        private readonly PhoneDisplayFormatter $phoneFormatter,
    ) {}

    public function execute(string $code): AppointmentLinkTarget
    {
        $link = $this->linkCodes->resolve($code, AppointmentLinkPurpose::Contact);

        if ($link === null) {
            return AppointmentLinkTarget::notFound();
        }

        return $this->target($link)->forAppointment((int) $link->appointment_schedule_id);
    }

    private function target(AppointmentLinkCode $link): AppointmentLinkTarget
    {
        foreach ([$link->appointment?->therapist?->phone, $link->therapistLocation?->phone] as $phone) {
            $e164 = $this->recipientNumber->toE164($phone);

            if ($e164 !== null) {
                return new AppointmentLinkTarget(true, redirectUrl: 'https://wa.me/'.ltrim($e164, '+'));
            }
        }

        return AppointmentLinkDetails::page($link, $this->recipientNumber, $this->phoneFormatter);
    }
}
