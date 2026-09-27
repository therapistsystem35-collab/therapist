<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

readonly class WipeExercisesData
{
    /**
     * @param  'active'|'inactive'|null  $activeStatus
     */
    public function __construct(
        public int $adminUserId,
        public bool $wipeAll = false,
        public ?string $activeStatus = null,
        public ?string $bodyArea = null,
        public ?string $targetMuscle = null,
    ) {}
}
