<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Enums;

/**
 * Optional title before a therapist's name. Stored as the value; shown as the label.
 */
enum TherapistTitle: string
{
    case Dr = 'dr';
    case Mr = 'mr';
    case Ms = 'ms';
    case Mrs = 'mrs';

    public function label(): string
    {
        return match ($this) {
            self::Dr => 'Dr.',
            self::Mr => 'Mr.',
            self::Ms => 'Ms.',
            self::Mrs => 'Mrs.',
        };
    }

    /**
     * "Dr. Rana Haddad", or the name alone when there is no title.
     */
    public static function prefix(?string $value, string $name): string
    {
        $title = self::tryFrom((string) $value);

        return $title === null || $name === '' ? $name : $title->label().' '.$name;
    }
}
