<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Repositories\WorkingHoursRepository;
use App\Domains\Booking\Services\BookingLocationGuard;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Support\BookingInt;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use App\Domains\Booking\Support\WritesBookingAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveWorkingHoursAction
{
    use ResolvesBookingTherapist;
    use WritesBookingAudit;

    public const int MAX_RANGES_PER_DAY = 6;

    public const int STEP_MINUTES = 15;

    public function __construct(
        private readonly WorkingHoursRepository $hours,
        private readonly BookingLocationGuard $guard,
        private readonly BookingSetupService $setup,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  array<int|string, mixed>  $ranges  weekday (0 = Sunday) => list of ['start' => 'HH:MM', 'end' => 'HH:MM'].
     *                                            Blank rows (both times empty) are ignored.
     */
    public function execute(mixed $locationId, array $ranges): void
    {
        $therapist = $this->therapist();
        $location = $this->guard->assertOwned($therapist->id, $locationId, 'location');

        $clean = $this->normalise($ranges, $location->name);

        DB::transaction(function () use ($therapist, $location, $clean): void {
            $this->setup->bootstrap($therapist);

            $before = $this->hours->rangesForLocation($therapist->id, $location->id);

            if ($this->sameRanges($before, $clean)) {
                return;
            }

            $this->hours->replaceForLocation($therapist->id, $location->id, $clean);

            $this->audit(
                $this->audit,
                AuditAction::BookingSettingsUpdated,
                $therapist,
                'booking_settings',
                null,
                ['section' => 'working_hours', 'location' => $location->name, 'working_hours' => $this->summary($before)],
                ['section' => 'working_hours', 'location' => $location->name, 'working_hours' => $this->summary($clean)],
            );
        });
    }

    /**
     * @param  array<int|string, mixed>  $ranges
     * @return array<int, list<array{start: string, end: string}>>
     */
    private function normalise(array $ranges, string $locationName): array
    {
        $out = [];

        foreach ($ranges as $weekday => $dayRanges) {
            $weekday = BookingInt::parse($weekday);

            if ($weekday === null) {
                throw ValidationException::withMessages(['hours' => __('booking.settings.errors.unknown_weekday')]);
            }

            if ($weekday < BookingWorkingHours::WEEKDAY_MIN || $weekday > BookingWorkingHours::WEEKDAY_MAX || ! is_array($dayRanges)) {
                throw ValidationException::withMessages(['hours' => __('booking.settings.errors.unknown_weekday')]);
            }

            // Messages name the day in the panel language; the audit summary keeps dayName() in English.
            $dayName = (string) __('booking.settings.days.'.$weekday);
            $parsed = [];

            foreach ($dayRanges as $range) {
                $start = trim((string) ($range['start'] ?? ''));
                $end = trim((string) ($range['end'] ?? ''));

                if ($start === '' && $end === '') {
                    continue;
                }

                $startMin = $this->minutes($start);
                $endMin = $this->minutes($end);

                if ($startMin === null || $endMin === null) {
                    throw ValidationException::withMessages([
                        'hours' => __('booking.settings.errors.hours_steps', ['day' => $dayName]),
                    ]);
                }

                if ($startMin >= $endMin) {
                    throw ValidationException::withMessages([
                        'hours' => __('booking.settings.errors.hours_order', ['day' => $dayName, 'start' => $start, 'end' => $end]),
                    ]);
                }

                $parsed[] = ['start' => $startMin, 'end' => $endMin];
            }

            if (count($parsed) > self::MAX_RANGES_PER_DAY) {
                throw ValidationException::withMessages([
                    'hours' => __('booking.settings.errors.hours_max', ['day' => $dayName, 'max' => self::MAX_RANGES_PER_DAY]),
                ]);
            }

            usort($parsed, fn (array $a, array $b): int => $a['start'] <=> $b['start']);

            foreach ($parsed as $i => $range) {
                if ($i > 0 && $range['start'] < $parsed[$i - 1]['end']) {
                    throw ValidationException::withMessages([
                        'hours' => __('booking.settings.errors.hours_overlap', ['day' => $dayName, 'location' => $locationName]),
                    ]);
                }
            }

            if ($parsed !== []) {
                $out[$weekday] = array_map(fn (array $r): array => [
                    'start' => $this->format($r['start']),
                    'end' => $this->format($r['end']),
                ], $parsed);
            }
        }

        ksort($out);

        return $out;
    }

    private function minutes(string $time): ?int
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::00)?$/', $time, $m)) {
            return null;
        }

        $total = ((int) $m[1]) * 60 + (int) $m[2];

        return $total % self::STEP_MINUTES === 0 ? $total : null;
    }

    private function format(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * @param  array<int, list<array{start: string, end: string}>>  $a
     * @param  array<int, list<array{start: string, end: string}>>  $b
     */
    private function sameRanges(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return $a === $b;
    }

    /**
     * @param  array<int, list<array{start: string, end: string}>>  $ranges
     * @return array<string, string>
     */
    private function summary(array $ranges): array
    {
        $out = [];

        foreach ($ranges as $weekday => $day) {
            $out[self::dayName($weekday)] = implode(', ', array_map(fn (array $r): string => $r['start'].' to '.$r['end'], $day));
        }

        return $out;
    }

    public static function dayName(int $weekday): string
    {
        return ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][$weekday] ?? 'Day';
    }
}
