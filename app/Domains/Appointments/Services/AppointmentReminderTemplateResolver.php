<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Domains\Appointments\DTO\AppointmentReminderTemplateData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderTemplateResolver;
use App\Domains\Automation\Exceptions\MessageDeliveryException;

final class AppointmentReminderTemplateResolver implements IAppointmentReminderTemplateResolver
{
    public function resolve(AppointmentLocationType $locationType): AppointmentReminderTemplateData
    {
        $metadata = $this->resolveMetadata($locationType);

        if ($metadata->contentSid === '') {
            throw new MessageDeliveryException(
                'WhatsApp delivery failed: '.$locationType->value.' appointment reminder content template SID is not configured.',
            );
        }

        return $metadata;
    }

    public function resolveMetadata(AppointmentLocationType $locationType): AppointmentReminderTemplateData
    {
        [$configKey, $templateName] = match ($locationType) {
            AppointmentLocationType::Clinic => [
                'services.twilio.whatsapp_appointment_reminder_template',
                'theralink_appointment_reminder',
            ],
            AppointmentLocationType::Private => [
                'services.twilio.whatsapp_appointment_reminder_private_template',
                'theralink_appointment_reminder_private',
            ],
        };

        return new AppointmentReminderTemplateData(
            contentSid: trim((string) config($configKey)),
            templateName: $templateName,
            locationType: $locationType,
        );
    }
}
