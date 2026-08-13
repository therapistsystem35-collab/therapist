<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class RelationshipClinicalDataCounts
{
    public function __construct(
        public int $cases = 0,
        public int $sessions = 0,
        public bool $hasClaimedAccount = false,
    ) {}

    public function isEmpty(): bool
    {
        return $this->cases === 0
            && $this->sessions === 0;
    }

    /**
     * @return list<string>
     */
    public function toReasonItems(): array
    {
        $items = [];

        if ($this->cases > 0) {
            $items[] = $this->cases === 1 ? 'You have 1 case' : "You have {$this->cases} cases";
        }

        if ($this->sessions > 0) {
            $items[] = $this->sessions === 1 ? 'You have 1 session' : "You have {$this->sessions} sessions";
        }

        if ($this->hasClaimedAccount) {
            $items[] = 'They have an active portal account';
        }

        return $items;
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

        if ($parts === []) {
            return $this->hasClaimedAccount
                ? 'This patient has an active account and cannot be removed.'
                : 'This patient has clinical records and cannot be removed.';
        }

        $message = 'Cannot remove this patient: '.implode(', ', $parts).' linked to this therapist relationship.';

        if ($this->hasClaimedAccount) {
            return 'This patient has an active account. '.$message;
        }

        return $message;
    }
}
