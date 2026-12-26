<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Domains\Appointments\Exceptions\InvalidAppointmentTimezoneException;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Therapists\Models\TherapistProfile;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Single source of truth for appointment time.
 *
 * An appointment's `date` + `time` are a wall clock. Every instant an engine
 * acts on (reminders, auto-close, past/future status) reads that wall clock in
 * the therapist's CURRENT practice zone (`therapist_profiles.timezone`), so a
 * practice zone change moves those instants without rewriting any row.
 *
 * `appointment_schedules.timezone` is a display label captured at create. It
 * only feeds the display* methods and never drives scheduling.
 *
 * Bound as a scoped service: the report-once memo and the instant cache live
 * for one request or one queued job.
 */
final class AppointmentClock
{
    /** Two days either side of a wall clock covers every zone offset (UTC-12 … UTC+14). */
    private const int TRANSITION_SCAN_SECONDS = 172_800;

    /** @var array<string, bool> */
    private static array $validZones = [];

    /** @var array<string, true> */
    private array $reportedZones = [];

    /** @var array<string, list<int>> */
    private array $candidateCache = [];

    /**
     * The zone that governs the appointment's instants: its therapist's
     * current practice zone.
     */
    public function zoneFor(AppointmentSchedule $appointment): string
    {
        $therapistId = (int) $appointment->therapist_id;

        return $therapistId > 0
            ? $this->practiceZone($therapistId)
            : TherapistTimezone::DEFAULT;
    }

    /**
     * The zone the appointment is labelled in (its stored snapshot). An
     * invalid or empty stored value falls back to the practice zone, then the
     * default zone, and is reported once. Display only.
     */
    public function displayZoneFor(AppointmentSchedule $appointment): string
    {
        $raw = $appointment->timezone;
        $stored = trim((string) ($raw ?? ''));

        if ($stored !== '' && $this->isValidZone($stored)) {
            return $stored;
        }

        // null = never set (unsaved model), not a bad stored value: fall back quietly.
        if ($raw !== null) {
            $this->reportInvalidZone($stored, 'appointment_schedules.timezone', (int) $appointment->id);
        }

        return $this->zoneFor($appointment);
    }

    /**
     * The therapist's current practice zone (therapist FK is users.id).
     */
    public function practiceZone(int $therapistId): string
    {
        $stored = trim((string) (TherapistProfile::query()
            ->where('user_id', $therapistId)
            ->value('timezone') ?? ''));

        if ($stored !== '' && $this->isValidZone($stored)) {
            return $stored;
        }

        if ($stored !== '') {
            $this->reportInvalidZone($stored, 'therapist_profiles.timezone', $therapistId);
        }

        return TherapistTimezone::DEFAULT;
    }

    public function isValidZone(string $zone): bool
    {
        if ($zone === '') {
            return false;
        }

        if (! array_key_exists($zone, self::$validZones)) {
            try {
                new DateTimeZone($zone);
                self::$validZones[$zone] = true;
            } catch (Throwable) {
                self::$validZones[$zone] = false;
            }
        }

        return self::$validZones[$zone];
    }

    /**
     * Start instant in the practice zone. Bulk callers that already resolved
     * the therapist's practice zone pass it to skip the per-row lookup.
     */
    public function startAt(AppointmentSchedule $appointment, ?string $practiceZone = null): CarbonImmutable
    {
        return $this->localToInstant(
            $this->dateString($appointment),
            $this->timeString($appointment),
            $practiceZone ?? $this->zoneFor($appointment),
        );
    }

    public function endAt(AppointmentSchedule $appointment, ?string $practiceZone = null): CarbonImmutable
    {
        $start = $this->startAt($appointment, $practiceZone);
        $minutes = max(0, (int) $appointment->duration);

        // Elapsed minutes, so a session that crosses a DST change keeps its real length.
        return CarbonImmutable::createFromTimestamp(
            $start->getTimestamp() + ($minutes * 60),
            $start->getTimezone(),
        );
    }

    /**
     * The wall clock read in the display zone, so a label's clock value and
     * abbreviation come from the same instant. Never for scheduling.
     */
    public function displayStartAt(AppointmentSchedule $appointment): CarbonImmutable
    {
        return $this->localToInstant(
            $this->dateString($appointment),
            $this->timeString($appointment),
            $this->displayZoneFor($appointment),
        );
    }

    /**
     * Interpret a wall clock in a zone. A repeated local time (autumn DST)
     * resolves to its first occurrence; a non-existent local time (spring
     * gap) moves forward by the length of the gap.
     */
    public function localToInstant(string $date, string $time, string $zone): CarbonImmutable
    {
        $zone = $this->isValidZone($zone) ? $zone : TherapistTimezone::DEFAULT;
        $time = $this->normalizeTime($time);
        $candidates = $this->localCandidates($date, $time, $zone);

        if ($candidates !== []) {
            return CarbonImmutable::createFromTimestamp($candidates[0], $zone);
        }

        // Spring-forward gap: PHP moves the wall clock forward by the gap length.
        return CarbonImmutable::parse($date.' '.$time, $zone);
    }

    public function nowFor(int $therapistId): CarbonImmutable
    {
        return CarbonImmutable::now($this->practiceZone($therapistId));
    }

    public function todayFor(int $therapistId): CarbonImmutable
    {
        return $this->nowFor($therapistId)->startOfDay();
    }

    /**
     * Friendly display-zone name plus the abbreviation in force at the
     * appointment's wall clock, e.g. "Beirut Time (EEST)".
     */
    public function labelFor(AppointmentSchedule $appointment): string
    {
        $zone = $this->displayZoneFor($appointment);

        return TherapistTimezone::label($zone).' ('.$this->displayStartAt($appointment)->format('T').')';
    }

    public function isNonexistentLocal(string $date, string $time, string $zone): bool
    {
        if (! $this->isValidZone($zone)) {
            return false;
        }

        return $this->localCandidates($date, $this->normalizeTime($time), $zone) === [];
    }

    public function isAmbiguousLocal(string $date, string $time, string $zone): bool
    {
        if (! $this->isValidZone($zone)) {
            return false;
        }

        return count($this->localCandidates($date, $this->normalizeTime($time), $zone)) > 1;
    }

    /**
     * Current instant in the storage zone. Only for writing naive
     * `timestamp without time zone` columns, which Laravel stores in the app
     * zone; never for wall-clock decisions.
     */
    public function storageNow(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('app.timezone'));
    }

    /**
     * Every instant whose local wall clock in $zone equals $date $time,
     * earliest first: none inside a DST gap, two inside a repeated hour.
     *
     * @return list<int>
     */
    private function localCandidates(string $date, string $time, string $zone): array
    {
        $key = $zone.'|'.$date.' '.$time;

        if (isset($this->candidateCache[$key])) {
            return $this->candidateCache[$key];
        }

        $tz = new DateTimeZone($zone);
        $naive = (new DateTimeImmutable($date.' '.$time, new DateTimeZone('UTC')))->getTimestamp();
        $transitions = $tz->getTransitions(
            $naive - self::TRANSITION_SCAN_SECONDS,
            $naive + self::TRANSITION_SCAN_SECONDS,
        );

        $offsets = [];

        if (is_array($transitions) && $transitions !== []) {
            foreach ($transitions as $transition) {
                $offsets[(int) $transition['offset']] = true;
            }
        } else {
            $offsets[$tz->getOffset(new DateTimeImmutable('@'.$naive))] = true;
        }

        $candidates = [];

        foreach (array_keys($offsets) as $offset) {
            $instant = $naive - $offset;

            if ($tz->getOffset(new DateTimeImmutable('@'.$instant)) === $offset) {
                $candidates[] = $instant;
            }
        }

        $candidates = array_values(array_unique($candidates));
        sort($candidates);

        return $this->candidateCache[$key] = $candidates;
    }

    private function dateString(AppointmentSchedule $appointment): string
    {
        $date = $appointment->date;

        return $date instanceof DateTimeInterface
            ? $date->format('Y-m-d')
            : substr((string) $date, 0, 10);
    }

    private function timeString(AppointmentSchedule $appointment): string
    {
        return (string) $appointment->time;
    }

    private function normalizeTime(string $time): string
    {
        $time = substr(trim($time), 0, 8);

        return strlen($time) === 5 ? $time.':00' : $time;
    }

    private function reportInvalidZone(string $stored, string $source, int $subjectId): void
    {
        $key = $source.'|'.$stored;

        if (isset($this->reportedZones[$key])) {
            return;
        }

        $this->reportedZones[$key] = true;

        report(new InvalidAppointmentTimezoneException(sprintf(
            'Unusable time zone "%s" in %s (id %d); falling back.',
            $stored,
            $source,
            $subjectId,
        )));
    }
}
