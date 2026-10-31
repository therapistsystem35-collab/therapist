<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Models\AppointmentLinkCode;
use Carbon\CarbonInterface;

interface IAppointmentLinkCodeRepository
{
    public function upsert(
        int $appointmentId,
        AppointmentLinkPurpose $purpose,
        string $codeHash,
        ?int $therapistLocationId,
        CarbonInterface $expiresAt,
    ): void;

    /**
     * The unexpired code with this hash and purpose, with its appointment, therapist and
     * location loaded. Marks it used.
     */
    public function findValid(string $codeHash, AppointmentLinkPurpose $purpose, CarbonInterface $now): ?AppointmentLinkCode;

    public function deleteExpired(CarbonInterface $now): int;
}
