<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Automation\Enums\WhatsAppTemplate;

final readonly class AppointmentReminderTemplateData
{
    /**
     * `templateName` is the Meta template name, as sent and as audited.
     */
    public function __construct(
        public string $templateName,
        public AppointmentLocationType $locationType,
        public WhatsAppTemplate $metaTemplate,
    ) {}
}
