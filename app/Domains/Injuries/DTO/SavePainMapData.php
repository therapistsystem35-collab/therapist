<?php

declare(strict_types=1);

namespace App\Domains\Injuries\DTO;

final readonly class SavePainMapData
{
    /**
     * @param  array<int, array{x: float, y: float, severity: string}>  $points
     */
    public function __construct(
        public int $injuryId,
        public int $therapistUserId,
        public int $patientUserId,
        public array $points,
    ) {}
}
