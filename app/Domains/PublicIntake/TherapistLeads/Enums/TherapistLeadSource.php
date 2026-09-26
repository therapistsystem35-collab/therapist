<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Enums;

enum TherapistLeadSource: string
{
    case Referral = 'referral';
    case ColdOutreach = 'cold_outreach';
    case Event = 'event';
    case Inbound = 'inbound';

    public function label(): string
    {
        return match ($this) {
            self::Referral => 'Referral',
            self::ColdOutreach => 'Cold outreach',
            self::Event => 'Event',
            self::Inbound => 'Inbound',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $source): string => $source->value,
            self::cases(),
        );
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $source) {
            $options[$source->value] = $source->label();
        }

        return $options;
    }
}
