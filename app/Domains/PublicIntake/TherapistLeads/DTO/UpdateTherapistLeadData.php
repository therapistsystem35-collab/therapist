<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;

final readonly class UpdateTherapistLeadData
{
    public function __construct(
        public int $leadId,
        public string $name,
        public string $phone,
        public TherapistLeadStatus $status,
        public ?string $notes,
        public ?string $followUpDate,
        public ?TherapistLeadSource $source,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $notes = trim((string) ($data['notes'] ?? ''));
        $followUpDate = trim((string) ($data['follow_up_date'] ?? ''));
        $sourceValue = trim((string) ($data['source'] ?? ''));

        return new self(
            leadId: (int) ($data['lead_id'] ?? 0),
            name: trim((string) ($data['name'] ?? '')),
            phone: trim((string) ($data['phone'] ?? '')),
            status: TherapistLeadStatus::tryFrom((string) ($data['status'] ?? ''))
                ?? TherapistLeadStatus::NotContacted,
            notes: $notes === '' ? null : $notes,
            followUpDate: $followUpDate === '' ? null : $followUpDate,
            source: $sourceValue === '' ? null : TherapistLeadSource::tryFrom($sourceValue),
        );
    }
}
