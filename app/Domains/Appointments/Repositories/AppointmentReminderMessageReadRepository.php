<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageReadRepository;
use App\Domains\Appointments\Models\AppointmentLinkClick;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Collection;

final class AppointmentReminderMessageReadRepository implements IAppointmentReminderMessageReadRepository
{
    public function findWithEvents(int $id): ?AppointmentReminderMessage
    {
        /** @var AppointmentReminderMessage|null */
        return AppointmentReminderMessage::query()
            ->with(['events' => static fn ($query) => $query->orderBy('occurred_at')->orderBy('id')])
            ->find($id);
    }

    public function clicksForAppointment(int $appointmentId): Collection
    {
        return AppointmentLinkClick::query()
            ->where('appointment_schedule_id', $appointmentId)
            ->orderBy('clicked_at')
            ->limit(200)
            ->get();
    }

    public function therapistProfileIdFor(int $therapistUserId): ?int
    {
        $id = TherapistProfile::query()->where('user_id', $therapistUserId)->value('id');

        return $id !== null ? (int) $id : null;
    }
}
