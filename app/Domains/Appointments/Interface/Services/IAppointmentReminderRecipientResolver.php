<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Services;

use App\Domains\Appointments\DTO\AppointmentReminderRecipientData;
use App\Domains\Appointments\Models\AppointmentSchedule;

interface IAppointmentReminderRecipientResolver
{
    public function resolve(AppointmentSchedule $appointment): ?AppointmentReminderRecipientData;
}
