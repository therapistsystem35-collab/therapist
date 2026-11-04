<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Interface\Repositories\IAppointmentLinkClickRepository;
use App\Domains\Appointments\Models\AppointmentLinkClick;
use Carbon\CarbonInterface;

final class AppointmentLinkClickRepository implements IAppointmentLinkClickRepository
{
    public function openedSince(int $appointmentId, AppointmentLinkPurpose $purpose, ?string $ipHash, CarbonInterface $since): bool
    {
        return AppointmentLinkClick::query()
            ->where('appointment_schedule_id', $appointmentId)
            ->where('purpose', $purpose->value)
            ->where('ip_hash', $ipHash)
            ->where('clicked_at', '>=', $since)
            ->exists();
    }

    public function record(int $appointmentId, AppointmentLinkPurpose $purpose, ?string $ipHash, ?string $userAgentClass, CarbonInterface $clickedAt): void
    {
        AppointmentLinkClick::query()->create([
            'appointment_schedule_id' => $appointmentId,
            'purpose' => $purpose,
            'ip_hash' => $ipHash,
            'user_agent_class' => $userAgentClass,
            'clicked_at' => $clickedAt,
        ]);
    }

    public function deleteBefore(CarbonInterface $cutoff): int
    {
        return AppointmentLinkClick::query()->where('clicked_at', '<', $cutoff)->delete();
    }
}
