<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Enums;

enum TherapistLeadType: string
{
    case Clinic = 'clinic';
    case Independent = 'independent';

    public function label(): string
    {
        return match ($this) {
            self::Clinic => 'Clinic',
            self::Independent => 'Independent',
        };
    }

    /**
     * Maps the label used in the lead file ("Clinic", "independent") to a case. Unknown text is null.
     */
    public static function fromFileLabel(?string $label): ?self
    {
        $needle = mb_strtolower(trim((string) $label));

        if ($needle === '') {
            return null;
        }

        foreach (self::cases() as $type) {
            if ($needle === $type->value || $needle === mb_strtolower($type->label())) {
                return $type;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $type): string => $type->value,
            self::cases(),
        );
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }
}
