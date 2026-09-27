<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Models\AppointmentStatusEvent;
use Illuminate\Support\Collection;

final class AppointmentStatusEventRepository
{
    public function record(
        AppointmentSchedule $appointment,
        ?AppointmentStatus $from,
        AppointmentStatus|string $to,
        AppointmentStatusSource $source,
        ?int $actorId,
    ): AppointmentStatusEvent {
        return AppointmentStatusEvent::query()->create([
            'appointment_schedule_id' => (int) $appointment->id,
            'therapist_id' => (int) $appointment->therapist_id,
            'from_status' => $from?->value,
            'to_status' => $to instanceof AppointmentStatus ? $to->value : $to,
            'actor_id' => $actorId,
            'source' => $source->value,
            'occurred_at' => now(),
        ]);
    }

    /**
     * @return Collection<int, AppointmentStatusEvent>
     */
    public function historyFor(int $appointmentId): Collection
    {
        return AppointmentStatusEvent::query()
            ->where('appointment_schedule_id', $appointmentId)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();
    }
}
