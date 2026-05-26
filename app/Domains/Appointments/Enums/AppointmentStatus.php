<?php

namespace App\Domains\Appointments\Enums;

enum AppointmentStatus: string
{
    case Confirmed  = 'confirmed';
    case Completed  = 'completed';
    case Cancelled  = 'cancelled';
    case NoShow     = 'noshow';

    // ─── Human-readable label ─────────────────────────────────────────────

    public function label(): string
    {
        return match($this) {
            self::Confirmed => 'Confirmed',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::NoShow    => 'No-show',
        };
    }

    // ─── Terminal = no further transitions allowed ────────────────────────

    public function isTerminal(): bool
    {
        return match($this) {
            self::Completed,
            self::Cancelled,
            self::NoShow    => true,
            self::Confirmed => false,
        };
    }

    // ─── Transition guard ─────────────────────────────────────────────────
    // Only confirmed has exits.
    // All three terminal statuses have no exits.

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function allowedTransitions(): array
    {
        return match($this) {
            self::Confirmed => [
                self::Completed,  // session done (manual or auto-job)
                self::Cancelled,  // called off
                self::NoShow,     // patient didn't appear
            ],
            self::Completed,
            self::Cancelled,
            self::NoShow    => [],
        };
    }

    // ─── Statuses the auto-close job targets ─────────────────────────────
    // Only confirmed appointments are auto-completed when end time passes.

    public static function autoCloseable(): array
    {
        return [self::Confirmed];
    }

    // ─── Active statuses (non-terminal) ──────────────────────────────────
    // Only confirmed is active — the only state where something can still happen.

    public static function active(): array
    {
        return [self::Confirmed];
    }

    // ─── All string values — for validation rules ─────────────────────────

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
