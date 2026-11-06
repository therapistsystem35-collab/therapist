<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\Repositories\BookingBlockRepository;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

/**
 * What a block would run into, shown before it is saved (spec 5.4.2, 5.4.3).
 * Read only: appointments and requests are never changed by a block.
 *
 * A timed block is one stretch from its start date and time to its end date and time, the same way the
 * availability engine reads it, so a block from Monday 14:00 to Wednesday 10:00 lists everything from
 * Monday afternoon to Wednesday morning.
 */
final class BookingBlockImpactService
{
    public function __construct(
        private readonly BookingBlockValidator $validator,
        private readonly BookingBlockRepository $blocks,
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
        $timed = $block['start_time'] !== null && $block['end_time'] !== null;
        $blockStart = $timed ? $this->at($block['start_date'], $block['start_time']) : null;
        $blockEnd = $timed ? $this->at($block['end_date'], $block['end_time']) : null;

        $appointments = $this->blocks
            ->scheduledAppointmentsBetween($therapist->id, $block['start_date'], $block['end_date'], $block['therapist_location_id'])
            ->filter(fn ($a): bool => ! $timed || $this->overlaps(
                $a->date->toDateString(),
                substr((string) $a->time, 0, 5),
                (int) $a->duration,
                $blockStart,
                $blockEnd,
            ))
            ->map(fn ($a): array => [
                'date' => $a->date->toDateString(),
                'time' => substr((string) $a->time, 0, 5),
                'patient' => $a->patient !== null ? $a->patient->fullName() : (string) ($a->guest_patient_name ?: __('booking.physio_calendar.request_patient')),
            ])
            ->values()->all();

        $requests = $this->blocks
            ->pendingRequestsBetween($therapist->id, $block['start_date'], $block['end_date'], $block['therapist_location_id'])
            ->filter(fn ($r): bool => ! $timed || $this->overlaps(
                $r->date->toDateString(),
                substr((string) $r->start_time, 0, 5),
                (int) $r->duration_min,
                $blockStart,
                $blockEnd,
            ))
            ->map(fn ($r): array => [
                'id' => (int) $r->id,
                'date' => $r->date->toDateString(),
                'time' => substr((string) $r->start_time, 0, 5),
                'patient' => (string) ($r->full_name ?: __('booking.physio_calendar.request_patient')),
            ])
            ->values()->all();

        return ['appointments' => $appointments, 'requests' => $requests];
    }

    /**
     * Wall clock comparison on the practice dates and times, as both are stored.
     */
    private function overlaps(string $date, string $startTime, int $durationMin, CarbonImmutable $blockStart, CarbonImmutable $blockEnd): bool
    {
        $start = $this->at($date, $startTime);
        $end = $start->addMinutes(max($durationMin, 1));

        return $start->lt($blockEnd) && $end->gt($blockStart);
    }

    private function at(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.substr($time, 0, 5), 'UTC');
    }
}
