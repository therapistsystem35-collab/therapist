<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Interface\Repositories;

interface IPainPointRepository
{
    /**
     * @param  array<int, array{x: float, y: float, severity: string}>  $points
     */
    public function replaceForInjury(int $injuryId, array $points): void;
}
