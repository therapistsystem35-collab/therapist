<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Models\AppointmentLinkCode;
use Carbon\CarbonInterface;

final class AppointmentLinkCodeRepository
{
    public function upsert(
        int $appointmentId,
        AppointmentLinkPurpose $purpose,
        string $codeHash,
        ?int $therapistLocationId,
        CarbonInterface $expiresAt,
    ): void {
        AppointmentLinkCode::query()->updateOrCreate(
            ['appointment_schedule_id' => $appointmentId, 'purpose' => $purpose->value],
            [
                'code_hash' => $codeHash,
                'therapist_location_id' => $therapistLocationId,
                'expires_at' => $expiresAt,
            ],
        );
    }

    /**
     * The unexpired code with this hash and purpose, with its appointment, therapist and
     * location loaded. Marks it used.
     */
    public function findValid(string $codeHash, AppointmentLinkPurpose $purpose, CarbonInterface $now): ?AppointmentLinkCode
    {
        /** @var AppointmentLinkCode|null $code */
        $code = AppointmentLinkCode::query()
            ->with(['appointment.therapist', 'therapistLocation'])
            ->where('code_hash', $codeHash)
            ->where('purpose', $purpose->value)
            ->where('expires_at', '>', $now)
            ->first();

        if ($code === null || $code->appointment === null) {
            return null;
        }

        AppointmentLinkCode::query()->whereKey($code->id)->update(['last_used_at' => $now]);

        return $code;
    }

    public function deleteExpired(CarbonInterface $now): int
    {
        return AppointmentLinkCode::query()->where('expires_at', '<=', $now)->delete();
    }
}
