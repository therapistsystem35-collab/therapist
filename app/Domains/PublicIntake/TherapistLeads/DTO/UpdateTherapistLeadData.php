<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;

final readonly class UpdateTherapistLeadData
{
    /**
     * phone, instagramHandle and email are raw form text; the action normalizes them and requires one.
     */
    public function __construct(
        public int $leadId,
        public string $name,
        public ?string $phone,
        public TherapistLeadStatus $status,
        public ?string $notes,
        public ?string $followUpDate,
        public ?TherapistLeadSource $source,
        public ?string $instagramHandle = null,
        public ?TherapistLeadType $type = null,
        public ?string $city = null,
        public ?string $region = null,
        public ?string $website = null,
        public ?int $followers = null,
        public ?string $foundAt = null,
        public ?string $email = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $fields = TherapistLeadFormFields::fromArray($data);

        return new self(
            leadId: (int) ($data['lead_id'] ?? 0),
            name: $fields->name,
            phone: $fields->phone,
            status: $fields->status,
            notes: $fields->notes,
            followUpDate: $fields->followUpDate,
            source: $fields->source,
            instagramHandle: $fields->instagramHandle,
            type: $fields->type,
            city: $fields->city,
            region: $fields->region,
            website: $fields->website,
            followers: $fields->followers,
            foundAt: $fields->foundAt,
            email: $fields->email,
        );
    }
}
