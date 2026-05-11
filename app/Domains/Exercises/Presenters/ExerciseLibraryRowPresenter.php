<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Presenters;

use App\Domains\Exercises\Models\Exercise;

/**
 * Maps an Exercise model to the shape consumed by the physio exercises UI (matches {@see Exercise} table columns).
 *
 * @return array<string, mixed>
 */
final class ExerciseLibraryRowPresenter
{
    public static function toArray(Exercise $exercise): array
    {
        return [
            'id' => $exercise->getKey(),
            'name' => $exercise->name,
            'desc' => (string) ($exercise->desc ?? ''),
            'instructions' => (string) ($exercise->instructions ?? ''),
            'target_munscle' => (string) ($exercise->target_munscle ?? ''),
            'body_area' => (string) ($exercise->body_area ?? ''),
            'difficulety_klevel' => (string) ($exercise->difficulety_klevel ?? ''),
            'equipment_needed' => (string) ($exercise->equipment_needed ?? ''),
        ];
    }
}
