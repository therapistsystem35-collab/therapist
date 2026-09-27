<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Enums;

enum TherapistLeadStatus: string
{
    case NotContacted = 'not_contacted';
    case Contacted = 'contacted';
    case Interested = 'interested';
    case FollowUpLater = 'follow_up_later';
    case NotInterested = 'not_interested';
    case Subscribed = 'subscribed';

    public function label(): string
    {
        return match ($this) {
            self::NotContacted => 'Not contacted',
            self::Contacted => 'Contacted',
            self::Interested => 'Interested',
            self::FollowUpLater => 'Follow up later',
            self::NotInterested => 'Not interested',
            self::Subscribed => 'Subscribed',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::cases(),
        );
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    public function isTerminal(): bool
    {
        return $this === self::NotInterested || $this === self::Subscribed;
    }
}
