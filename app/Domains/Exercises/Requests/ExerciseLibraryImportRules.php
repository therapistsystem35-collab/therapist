<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Requests;

/**
 * Request rules of the admin exercise library import page: range import, wipe filters, delete by name.
 */
final class ExerciseLibraryImportRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function range(): array
    {
        return [
            'from_source_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'to_source_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'gte:from_source_id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function rangeAttributes(): array
    {
        return [
            'from_source_id' => 'from exercise id',
            'to_source_id' => 'to exercise id',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function wipeFilters(): array
    {
        return [
            'active_status' => ['sometimes', 'nullable', 'string', 'in:active,inactive'],
            'body_area' => ['sometimes', 'nullable', 'string', 'max:120'],
            'target_muscle' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function destroy(): array
    {
        return ['exercise_id' => ['required', 'string']];
    }
}
