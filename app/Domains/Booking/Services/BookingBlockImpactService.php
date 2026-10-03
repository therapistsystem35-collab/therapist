<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\Interface\IBookingBlockRepository;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

/**
 * What a block would run into, shown before it is saved (spec 5.4.2, 5.4.3).
 * Read only: appointments and requests are never changed by a block.
 */
final class BookingBlockImpactService
{
    public function __construct(
        private readonly BookingBlockValidator $validator,
        private readonly IBookingBlockRepository $blocks,
    ) {}

    /**
     * @return array{
     *     appointments: list<array{date: string, time: string, patient: string}>,
     *     requests: list<array{id: int, date: string, time: string, patient: string}>
     * }
     */
    public function preview(User $therapist, CreateBookingBlockData $data): array
    {
        $block = $this->validator->normalise($therapist, $data);
        $partial = $block['start_time'] !== null;

        $appointments = $this->blocks
            ->scheduledAppointmentsBetween($therapist->id, $block['start_date'], $block['end_date'], $block['therapist_location_id'])
            ->filter(fn ($a): bool => ! $partial || $this->overlaps(
                substr((string) $a->time, 0, 5),
                (int) $a->duration,
                $block['start_time'],
                $block['end_time'],
            ))
            ->map(fn ($a): array => [
                'date' => $a->date->toDateString(),
                'time' => substr((string) $a->time, 0, 5),
                'patient' => $a->patient !== null ? $a->patient->fullName() : (string) ($a->guest_patient_name ?: 'Patient'),
            ])
            ->values()->all();

        $requests = $this->blocks
            ->pendingRequestsBetween($therapist->id, $block['start_date'], $block['end_date'], $block['therapist_location_id'])
            ->filter(fn ($r): bool => ! $partial || $this->overlaps(
                substr((string) $r->start_time, 0, 5),
                (int) $r->duration_min,
                $block['start_time'],
                $block['end_time'],
            ))
            ->map(fn ($r): array => [
                'id' => (int) $r->id,
                'date' => $r->date->toDateString(),
                'time' => substr((string) $r->start_time, 0, 5),
                'patient' => (string) ($r->full_name ?: 'Patient'),
            ])
            ->values()->all();

        return ['appointments' => $appointments, 'requests' => $requests];
    }

    private function overlaps(string $startTime, int $durationMin, string $blockStart, string $blockEnd): bool
    {
        $day = CarbonImmutable::parse('2000-01-01');
        $apptStart = $day->setTimeFromTimeString($startTime);
        $apptEnd = $apptStart->addMinutes(max($durationMin, 1));

        return $apptStart->lt($day->setTimeFromTimeString($blockEnd))
            && $apptEnd->gt($day->setTimeFromTimeString($blockStart));
    }
}
