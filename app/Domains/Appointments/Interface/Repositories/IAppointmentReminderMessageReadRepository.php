<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Domains\Appointments\Models\AppointmentLinkClick;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use Illuminate\Support\Collection;

/** Admin reads of one WhatsApp reminder's detail. Bounded queries. */
interface IAppointmentReminderMessageReadRepository
{
    public function findWithEvents(int $id): ?AppointmentReminderMessage;

    /**
     * Opens of the appointment's map and contact links, oldest first.
     *
     * @return Collection<int, AppointmentLinkClick>
     */
    public function clicksForAppointment(int $appointmentId): Collection;

    public function therapistProfileIdFor(int $therapistUserId): ?int;
}
