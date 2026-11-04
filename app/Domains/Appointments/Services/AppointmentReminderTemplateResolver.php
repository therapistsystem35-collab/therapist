<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Domains\Appointments\DTO\AppointmentReminderTemplateData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Automation\Enums\WhatsAppTemplate;

final class AppointmentReminderTemplateResolver
{
    /**
     * The approved Meta template for the appointment's location type. Sent by name, so nothing
     * needs configuring.
     */
    public function resolve(AppointmentLocationType $locationType): AppointmentReminderTemplateData
    {
        $template = match ($locationType) {
            AppointmentLocationType::Clinic => WhatsAppTemplate::AppointmentReminder,
            AppointmentLocationType::Private => WhatsAppTemplate::AppointmentReminderPrivate,
        };

        return new AppointmentReminderTemplateData(
            templateName: $template->metaName(),
            locationType: $locationType,
            metaTemplate: $template,
        );
    }
}
