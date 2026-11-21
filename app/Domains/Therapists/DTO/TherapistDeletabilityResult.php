<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

readonly class TherapistDeletabilityResult
{
    /**
     * @param  list<string>  $blockingReasons
     */
    public function __construct(
        public bool $canDelete,
        public array $blockingReasons = [],
    ) {}

    public function message(): string
    {
        if ($this->canDelete) {
            return '';
        }

        return implode(' ', $this->blockingReasons);
    }
}
