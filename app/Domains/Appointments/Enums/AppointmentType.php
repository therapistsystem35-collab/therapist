<?php

namespace App\Domains\Appointments\Enums;

enum AppointmentType: string
{
    case Initial       = 'initial';
    case FollowUp      = 'followup';
    case ReAssessment  = 'reassessment';
    case Discharge     = 'discharge';

    // ─── Human-readable label ─────────────────────────────────────────────

    public function label(): string
    {
        return match($this) {
            self::Initial      => 'Initial',
            self::FollowUp     => 'Follow-up',
            self::ReAssessment => 'Re-assessment',
            self::Discharge    => 'Discharge',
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
