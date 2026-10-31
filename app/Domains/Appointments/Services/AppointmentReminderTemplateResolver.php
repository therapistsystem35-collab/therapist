<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Domains\Appointments\DTO\AppointmentReminderTemplateData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Support\WhatsAppProvider;

final class AppointmentReminderTemplateResolver
{
    /**
     * Twilio needs a configured Content SID. Meta sends by template name, so a missing Twilio SID
     * does not stop reminders once WHATSAPP_PROVIDER=meta.
     */
    public function resolve(AppointmentLocationType $locationType): AppointmentReminderTemplateData
    {
        $metadata = $this->resolveMetadata($locationType);

        if ($metadata->contentSid === '' && ! WhatsAppProvider::isMeta()) {
            throw new MessageDeliveryException(
                'WhatsApp delivery failed: '.$locationType->value.' appointment reminder content template SID is not configured.',
            );
        }

        return $metadata;
    }

    public function resolveMetadata(AppointmentLocationType $locationType): AppointmentReminderTemplateData
    {
        [$configKey, $twilioName, $metaTemplate] = match ($locationType) {
            AppointmentLocationType::Clinic => [
                'services.twilio.whatsapp_appointment_reminder_template',
                'theralink_appointment_reminder',
                WhatsAppTemplate::AppointmentReminder,
            ],
            AppointmentLocationType::Private => [
                'services.twilio.whatsapp_appointment_reminder_private_template',
                'theralink_appointment_reminder_private',
                WhatsAppTemplate::AppointmentReminderPrivate,
            ],
        };

        return new AppointmentReminderTemplateData(
            contentSid: trim((string) config($configKey)),
            templateName: WhatsAppProvider::isMeta() ? $metaTemplate->metaName() : $twilioName,
            locationType: $locationType,
            metaTemplate: $metaTemplate,
        );
    }
}
