<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Exercises;

use Spatie\LaravelData\Data;

/** The running library import or wipe (ExerciseLibraryBatchPresenter::progress). */
final class ExerciseImportProgressData extends Data
{
    public function __construct(
        public bool $active,
        public int $percent,
        public int $processed,
        public int $total,
        public string $label,
        /** import, wipe, or '' */
        public string $kind,
    ) {}
}
