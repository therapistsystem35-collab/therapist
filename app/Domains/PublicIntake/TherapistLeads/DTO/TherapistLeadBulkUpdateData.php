<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;

/**
 * A bulk change on the selected leads. status null leaves status alone. The follow-up date is
 * changed only when changeFollowUp is true; followUpDate null then clears it.
 */
final readonly class TherapistLeadBulkUpdateData
{
    /**
     * @param  list<int>  $leadIds
     */
    public function __construct(
        public array $leadIds,
        public ?TherapistLeadStatus $status,
        public bool $changeFollowUp,
        public ?string $followUpDate,
        public ?int $actorId,
    ) {}

    /**
     * @param  array<int, mixed>  $leadIds
     */
    public static function make(
        array $leadIds,
        ?TherapistLeadStatus $status,
        bool $changeFollowUp,
        ?string $followUpDate,
        ?int $actorId,
    ): self {
        $date = trim((string) $followUpDate);

        return new self(
            leadIds: TherapistLeadBulkActionData::cleanIds($leadIds),
            status: $status,
            changeFollowUp: $changeFollowUp,
            followUpDate: $date === '' ? null : $date,
            actorId: $actorId,
        );
    }
}
