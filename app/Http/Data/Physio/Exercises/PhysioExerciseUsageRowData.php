<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Exercises;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A session of this therapist that used the exercise, with the dose given. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioExerciseUsageRowData extends Data
{
    public function __construct(
        public string $id,
        public ?string $injuryTitle,
        public ?string $injuryBodyArea,
        public string $patientName,
        public ?string $date,
        public ?string $dateIso,
        public ?int $sets,
        public ?int $reps,
        public null|int|float $weight,
        public string $weightLabel,
        public ?int $durationSeconds,
        public string $durationLabel,
        public ?string $notes,
    ) {}

    /** @param  array<string, mixed>  $row  PhysioExerciseSessionUsageRowPresenter row */
    public static function forRow(array $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row['session_exercise_id']),
            injuryTitle: $row['injury_title'],
            injuryBodyArea: $row['injury_body_area'],
            patientName: (string) $row['patient_name'],
            date: $row['date'],
            dateIso: $row['date_iso'],
            sets: $row['sets'],
            reps: $row['reps'],
            weight: $row['weight'],
            weightLabel: (string) $row['weight_label'],
            durationSeconds: $row['duration_seconds'],
            durationLabel: (string) $row['duration_label'],
            notes: $row['notes'],
        );
    }
}
