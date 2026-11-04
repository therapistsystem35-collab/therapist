<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Models\BookingStrike;
use Carbon\CarbonImmutable;

final class StrikeRepository implements IStrikeRepository
{
    public function countFor(int $therapistId, string $phoneHash): int
    {
        return BookingStrike::query()
            ->where('therapist_id', $therapistId)
            ->where('phone_hash', $phoneHash)
            ->count();
    }

    public function findForAppointment(int $appointmentId): ?BookingStrike
    {
        return BookingStrike::query()->where('appointment_schedule_id', $appointmentId)->first();
    }

    public function findForAppointmentForUpdate(int $appointmentId): ?BookingStrike
    {
        return BookingStrike::query()->where('appointment_schedule_id', $appointmentId)->lockForUpdate()->first();
    }

    public function add(int $therapistId, string $phoneHash, int $appointmentId, CarbonImmutable $at): BookingStrike
    {
        return BookingStrike::query()->firstOrCreate(
            ['appointment_schedule_id' => $appointmentId],
            [
                'therapist_id' => $therapistId,
                'phone_hash' => $phoneHash,
                'created_at' => $at->setTimezone((string) config('app.timezone')),
            ],
        );
    }

    public function remove(BookingStrike $strike): void
    {
        $strike->delete();
    }

    public function deleteFor(int $therapistId, string $phoneHash): int
    {
        return BookingStrike::query()
            ->where('therapist_id', $therapistId)
            ->where('phone_hash', $phoneHash)
            ->delete();
    }
}
