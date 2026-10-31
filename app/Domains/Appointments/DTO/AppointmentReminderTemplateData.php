<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Automation\Enums\WhatsAppTemplate;

final readonly class AppointmentReminderTemplateData
{
    /**
     * `templateName` is the name of the template that is actually sent: the Twilio Content
     * Template name, or the Meta template name when WHATSAPP_PROVIDER=meta.
     */
    public function __construct(
        public string $contentSid,
        public string $templateName,
        public AppointmentLocationType $locationType,
        public WhatsAppTemplate $metaTemplate,
    ) {}
}
