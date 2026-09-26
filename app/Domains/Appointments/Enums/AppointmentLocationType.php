<?php

namespace App\Domains\Appointments\Enums;

enum AppointmentLocationType: string
{
    case Clinic = 'clinic';
    case Private = 'private';

    // ─── Human-readable label ─────────────────────────────────────────────

    public function label(): string
    {
        return match ($this) {
            self::Clinic => 'Clinic',
            self::Private => 'Private',
        };
    }

    // ─── All string values — for validation rules ─────────────────────────

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    // ─── [value => label] array — for select dropdowns ────────────────────

    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
