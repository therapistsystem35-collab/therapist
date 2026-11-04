<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use App\Domains\Booking\Models\BookingStrike;
use Carbon\CarbonImmutable;

interface IStrikeRepository
{
    public function countFor(int $therapistId, string $phoneHash): int;

    public function findForAppointment(int $appointmentId): ?BookingStrike;

    /** The same row, locked for the rest of the transaction. */
    public function findForAppointmentForUpdate(int $appointmentId): ?BookingStrike;

    /**
     * Idempotent: the unique appointment id makes a second call return the existing row.
     */
    public function add(int $therapistId, string $phoneHash, int $appointmentId, CarbonImmutable $at): BookingStrike;

    public function remove(BookingStrike $strike): void;

    /**
     * Deletes every strike of one phone with one therapist. Returns how many were removed.
     */
    public function deleteFor(int $therapistId, string $phoneHash): int;
}
