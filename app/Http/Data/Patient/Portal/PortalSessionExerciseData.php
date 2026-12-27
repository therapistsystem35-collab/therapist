<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** An exercise of a session as the patient sees it; `weight` is formatted ("2.5", "3"). */
final class PortalSessionExerciseData extends Data
{
    /**
     * @param  list<ExerciseDocumentLinkData>  $documents
     */
    public function __construct(
        public ?string $name,
        public ?int $sets,
        public ?int $reps,
        public ?int $durationSeconds,
        public ?string $weight,
        public ?string $equipment,
        public ?string $notes,
        public ?string $videoUrl,
        public array $documents,
    ) {}
}
