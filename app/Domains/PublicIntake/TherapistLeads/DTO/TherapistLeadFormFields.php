<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;

/**
 * Shared parsing of the lead form array (snake_case keys, as bound in the page) for the create
 * and update DTOs. Blank text becomes null.
 */
final readonly class TherapistLeadFormFields
{
    private function __construct(
        public string $name,
        public ?string $phone,
        public TherapistLeadStatus $status,
        public ?string $notes,
        public ?string $followUpDate,
        public ?TherapistLeadSource $source,
        public ?string $instagramHandle,
        public ?string $email,
        public ?TherapistLeadType $type,
        public ?string $city,
        public ?string $region,
        public ?string $website,
        public ?int $followers,
        public ?string $foundAt,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $followers = self::text($data, 'followers');

        return new self(
            name: trim((string) ($data['name'] ?? '')),
            phone: self::text($data, 'phone'),
            status: TherapistLeadStatus::tryFrom((string) ($data['status'] ?? ''))
                ?? TherapistLeadStatus::NotContacted,
            notes: self::text($data, 'notes'),
            followUpDate: self::text($data, 'follow_up_date'),
            source: TherapistLeadSource::tryFrom((string) self::text($data, 'source')),
            instagramHandle: self::text($data, 'instagram_handle'),
            email: self::text($data, 'email'),
            type: TherapistLeadType::tryFrom((string) self::text($data, 'type')),
            city: self::text($data, 'city'),
            region: self::text($data, 'region'),
            website: self::text($data, 'website'),
            followers: $followers !== null && ctype_digit($followers) ? (int) $followers : null,
            foundAt: self::text($data, 'found_at'),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
