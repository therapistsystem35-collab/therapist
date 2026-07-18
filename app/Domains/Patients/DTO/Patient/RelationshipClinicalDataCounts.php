<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class RelationshipClinicalDataCounts
{
    public function __construct(
        public int $cases = 0,
        public int $sessions = 0,
    ) {}

    public function isEmpty(): bool
    {
        return $this->cases === 0
            && $this->sessions === 0;
    }

    public function toBlockingMessage(): string
    {
        $parts = [];

        if ($this->cases > 0) {
            $parts[] = $this->cases === 1 ? '1 case' : "{$this->cases} cases";
        }

        if ($this->sessions > 0) {
            $parts[] = $this->sessions === 1 ? '1 session' : "{$this->sessions} sessions";
        }

        return 'Cannot remove this patient: '.implode(', ', $parts).' linked to this therapist relationship.';
    }
}
