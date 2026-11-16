<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

/**
 * The selected leads for a bulk delete or export, and who asked.
 */
final readonly class TherapistLeadBulkActionData
{
    /**
     * @param  list<int>  $leadIds
     */
    public function __construct(
        public array $leadIds,
        public ?int $actorId,
    ) {}

    /**
     * @param  array<int, mixed>  $leadIds  untrusted ids from the page; non-positive and repeated ids are dropped
     */
    public static function fromIds(array $leadIds, ?int $actorId): self
    {
        return new self(self::cleanIds($leadIds), $actorId);
    }

    /**
     * @param  array<int, mixed>  $leadIds
     * @return list<int>
     */
    public static function cleanIds(array $leadIds): array
    {
        $ids = [];

        foreach ($leadIds as $id) {
            if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                $value = (int) $id;

                if ($value > 0) {
                    $ids[$value] = $value;
                }
            }
        }

        return array_values($ids);
    }
}
