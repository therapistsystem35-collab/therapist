<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Services;

use App\Domains\Appointments\DTO\AppointmentReminderTemplateData;
use App\Domains\Appointments\Enums\AppointmentLocationType;

interface IAppointmentReminderTemplateResolver
{
    public function resolve(AppointmentLocationType $locationType): AppointmentReminderTemplateData;

    public function resolveMetadata(AppointmentLocationType $locationType): AppointmentReminderTemplateData;
}
