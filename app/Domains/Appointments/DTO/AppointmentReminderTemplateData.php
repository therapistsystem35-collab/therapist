<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

use App\Domains\Appointments\Enums\AppointmentLocationType;

final readonly class AppointmentReminderTemplateData
{
    public function __construct(
        public string $contentSid,
        public string $templateName,
        public AppointmentLocationType $locationType,
    ) {}
}
