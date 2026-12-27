<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Exercises;

use Spatie\LaravelData\Data;

/** POST /api/admin/exercise-library-import/wipe-preview: how many exercises a wipe would remove. */
final class ExerciseWipePreviewData extends Data
{
    public function __construct(
        public int $count,
    ) {}
}
