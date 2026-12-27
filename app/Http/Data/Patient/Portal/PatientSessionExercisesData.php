<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use Spatie\LaravelData\Data;

/** GET /api/patient/sessions/{session}: a session's notes and exercises. */
final class PatientSessionExercisesData extends Data
{
    /**
     * @param  list<PortalSessionExerciseData>  $exercises
     */
    public function __construct(
        public string $date,
        public ?string $dateIso,
        public ?string $notes,
        public ?string $feedback,
        public ?string $treatment,
        public array $exercises,
    ) {}

    public static function forSession(WorkoutSession $session): self
    {
        return new self(
            date: $session->session_date->format(DisplayDate::FORMAT),
            dateIso: $session->session_date->format('Y-m-d'),
            notes: filled($session->notes) ? (string) $session->notes : null,
            feedback: filled($session->feedback) ? (string) $session->feedback : null,
            treatment: filled($session->treatment) ? (string) $session->treatment : null,
            exercises: $session->sessionExercises->map(static function (SessionExercise $row): PortalSessionExerciseData {
                $exercise = $row->exercise;

                return new PortalSessionExerciseData(
                    name: filled($exercise?->name) ? (string) $exercise->name : null,
                    sets: $row->sets,
                    reps: $row->reps,
                    durationSeconds: $row->duration_seconds,
                    weight: $row->weight === null ? null : rtrim(rtrim(number_format((float) $row->weight, 1, '.', ''), '0'), '.'),
                    equipment: filled($row->eequipment) ? (string) $row->eequipment : null,
                    notes: filled($row->notes) ? (string) $row->notes : null,
                    videoUrl: filled($exercise?->video_url) ? trim((string) $exercise->video_url) : null,
                    documents: ($exercise->documents ?? collect())->map(static fn ($document): ExerciseDocumentLinkData => new ExerciseDocumentLinkData(
                        id: EncryptedId::encode((int) $document->id),
                        name: filled($document->file_name) ? (string) $document->file_name : null,
                        isImage: (bool) $document->isImage(),
                    ))->values()->all(),
                );
            })->values()->all(),
        );
    }
}
