<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Repositories;

use App\Domains\Injuries\Interface\Repositories\IPainPointRepository;
use App\Domains\Injuries\Models\PainPoint;
use Illuminate\Support\Facades\DB;

class PainPointRepository implements IPainPointRepository
{
    /**
     * @param  array<int, array{x: float, y: float, severity: string}>  $points
     */
    public function replaceForInjury(int $injuryId, array $points): void
    {
        DB::transaction(function () use ($injuryId, $points): void {
            PainPoint::query()->where('injury_id', $injuryId)->delete();

            if ($points === []) {
                return;
            }

            $now = now();

            $rows = array_map(static fn (array $point): array => [
                'injury_id' => $injuryId,
                'x' => $point['x'],
                'y' => $point['y'],
                'severity' => $point['severity'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $points);

            PainPoint::query()->insert($rows);
        });
    }
}
