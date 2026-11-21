<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Enums;

enum TherapistLeadContactMethod: string
{
    case Phone = 'phone';
    case InstagramOnly = 'instagram_only';
    case EmailOnly = 'email_only';

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'Has phone',
            self::InstagramOnly => 'Instagram only',
            self::EmailOnly => 'Email only',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $method) {
            $options[$method->value] = $method->label();
        }

        return $options;
    }
}
