<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Services;

use App\Domains\Appointments\Models\AppointmentSchedule;
use Carbon\CarbonImmutable;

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
 */
interface IAppointmentClock
{
    /**
     * The zone that governs the appointment's instants: its therapist's
     * current practice zone.
     */
    public function zoneFor(AppointmentSchedule $appointment): string;

    /**
     * The zone the appointment is labelled in (its stored snapshot). An
     * invalid or empty stored value falls back to the practice zone, then the
     * default zone, and is reported once. Display only.
     */
    public function displayZoneFor(AppointmentSchedule $appointment): string;

    /**
     * The therapist's current practice zone (therapist FK is users.id).
     */
    public function practiceZone(int $therapistId): string;

    public function isValidZone(string $zone): bool;

    /**
     * Start instant in the practice zone. Bulk callers that already resolved
     * the therapist's practice zone pass it to skip the per-row lookup.
     */
    public function startAt(AppointmentSchedule $appointment, ?string $practiceZone = null): CarbonImmutable;

    public function endAt(AppointmentSchedule $appointment, ?string $practiceZone = null): CarbonImmutable;

    /**
     * The wall clock read in the display zone, so a label's clock value and
     * abbreviation come from the same instant. Never for scheduling.
     */
    public function displayStartAt(AppointmentSchedule $appointment): CarbonImmutable;

    /**
     * Interpret a wall clock in a zone. A repeated local time (autumn DST)
     * resolves to its first occurrence; a non-existent local time (spring
     * gap) moves forward by the length of the gap.
     */
    public function localToInstant(string $date, string $time, string $zone): CarbonImmutable;

    public function nowFor(int $therapistId): CarbonImmutable;

    public function todayFor(int $therapistId): CarbonImmutable;

    /**
     * Friendly display-zone name plus the abbreviation in force at the
     * appointment's wall clock, e.g. "Beirut Time (EEST)".
     */
    public function labelFor(AppointmentSchedule $appointment): string;

    public function isNonexistentLocal(string $date, string $time, string $zone): bool;

    public function isAmbiguousLocal(string $date, string $time, string $zone): bool;

    /**
     * Current instant in the storage zone. Only for writing naive
     * `timestamp without time zone` columns, which Laravel stores in the app
     * zone; never for wall-clock decisions.
     */
    public function storageNow(): CarbonImmutable;
}
