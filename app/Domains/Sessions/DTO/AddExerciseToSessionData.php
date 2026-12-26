<?php

declare(strict_types=1);

namespace App\Domains\Sessions\DTO;

final class AddExerciseToSessionData
{
    public function __construct(
        public readonly int $sessionId,
        public readonly int $exerciseId,
        public readonly ?int $sets,
        public readonly ?int $reps,
        public readonly ?float $weight,
        public readonly ?int $durationSeconds,
        public readonly ?string $equipment,
        public readonly ?string $notes,
        public readonly ?int $timesPerDay = null,
        public readonly ?int $daysPerWeek = null,
        public readonly ?string $side = null,
        /** Null keeps the row's current value on update, and means homework on add. */
        public readonly ?bool $isHomework = null,
    ) {}
}
