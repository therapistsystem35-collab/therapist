<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use Carbon\CarbonInterface;

/** The append-only log of map and contact link opens. */
interface IAppointmentLinkClickRepository
{
    /** True when this link was opened from this IP since $since (a reload, folded into one click). */
    public function openedSince(int $appointmentId, AppointmentLinkPurpose $purpose, ?string $ipHash, CarbonInterface $since): bool;

    public function record(int $appointmentId, AppointmentLinkPurpose $purpose, ?string $ipHash, ?string $userAgentClass, CarbonInterface $clickedAt): void;

    public function deleteBefore(CarbonInterface $cutoff): int;
}
