<?php

namespace App\Domains\Appointments\Enums;

enum AppointmentStatus: string
{
    // "Scheduled" (was "Confirmed" in Phase 1) — the therapist has booked
    // the slot but the session has not yet happened. "Confirmed" implied
    // patient-side confirmation, which is Phase 2 online-booking language
    // and was confusing for the therapist-driven Phase 1 flow.
    case Scheduled  = 'scheduled';
    case Completed  = 'completed';
    case Cancelled  = 'cancelled';
    // "Missed" replaces "NoShow"/"no-show" — the therapist UI is the only
    // consumer and the shorter word reads more naturally inside a status pill.
    // The DB stores the lowercase value 'missed'; legacy 'noshow' rows are
    // rewritten by 2026_05_28_000001_rename_appointment_statuses.
    case Missed     = 'missed';

    // ─── Human-readable label ─────────────────────────────────────────────

    public function label(): string
    {
        return match($this) {
            self::Scheduled => 'Scheduled',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::Missed    => 'Missed',
        };
    }

    // ─── Terminal = no further transitions allowed ────────────────────────
    // Every status is reversible by the therapist — Completed → Scheduled
    // for a mis-clicked complete, Missed → Scheduled when the patient
    // actually showed late, etc. No status is terminal anymore.

    public function isTerminal(): bool
    {
        return false;
    }

    // ─── Transition guard ─────────────────────────────────────────────────
    // Every status now has at least one exit. A status cannot transition
    // to itself (avoids no-op writes + lets the service throw a clean
    // "already X" instead of a silent write).

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function allowedTransitions(): array
    {
        return match($this) {
            // Scheduled can move to any closed state.
            self::Scheduled => [
                self::Completed,
                self::Cancelled,
                self::Missed,
            ],
            // Completed can be reverted (mis-clicked complete) or switched
            // to a different closed state without going back to Scheduled
            // first.
            self::Completed => [
                self::Scheduled,
                self::Cancelled,
                self::Missed,
            ],
            // Cancelled / Missed can revert to Scheduled, or flip directly
            // to another closed state — same flexibility as Completed.
            self::Cancelled => [
                self::Scheduled,
                self::Completed,
                self::Missed,
            ],
            self::Missed    => [
                self::Scheduled,
                self::Completed,
                self::Cancelled,
            ],
        };
    }

    // ─── Statuses the auto-close job targets ─────────────────────────────
    // Only Scheduled appointments are auto-completed when end time passes.

    public static function autoCloseable(): array
    {
        return [self::Scheduled];
    }

    // ─── Active statuses (non-terminal) ──────────────────────────────────
    // Only Scheduled is active — the only state where something can still happen.

    public static function active(): array
    {
        return [self::Scheduled];
    }

    // ─── All string values — for validation rules ─────────────────────────

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
