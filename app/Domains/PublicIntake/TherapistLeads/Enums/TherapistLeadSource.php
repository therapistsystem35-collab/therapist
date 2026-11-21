<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Enums;

enum TherapistLeadSource: string
{
    case Referral = 'referral';
    case ColdOutreach = 'cold_outreach';
    case Event = 'event';
    case Inbound = 'inbound';
    case GoogleMaps = 'google_maps';
    case InstagramSearch = 'instagram_search';
    case InstagramGoogle = 'instagram_google';
    case InstagramHashtag = 'instagram_hashtag';
    case Instagram = 'instagram';
    case Directory = 'directory';

    public function label(): string
    {
        return match ($this) {
            self::Referral => 'Referral',
            self::ColdOutreach => 'Cold outreach',
            self::Event => 'Event',
            self::Inbound => 'Inbound',
            self::GoogleMaps => 'Google Maps',
            self::InstagramSearch => 'Instagram search',
            self::InstagramGoogle => 'Instagram (Google)',
            self::InstagramHashtag => 'Instagram hashtag',
            self::Instagram => 'Instagram',
            self::Directory => 'Directory',
        };
    }

    /**
     * Maps the label used in the lead file ("Google Maps", "instagram search") to a case,
     * ignoring case and surrounding spaces. The stored value is accepted too. Unknown text is null.
     */
    public static function fromFileLabel(?string $label): ?self
    {
        $needle = mb_strtolower(trim((string) $label));

        if ($needle === '') {
            return null;
        }

        foreach (self::cases() as $source) {
            if ($needle === $source->value || $needle === mb_strtolower($source->label())) {
                return $source;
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
