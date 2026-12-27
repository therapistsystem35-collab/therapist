<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Sessions\Models\SessionExercise;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An exercise given in a session, with its dose. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SessionExerciseRowData extends Data
{
    public function __construct(
        public string $id,
        /** The library exercise (the id the library routes use), null when it no longer exists. */
        public ?string $exerciseId,
        public string $name,
        public ?string $bodyArea,
        public ?int $sets,
        public ?int $reps,
        public ?float $weight,
        public ?int $durationSeconds,
        public ?int $timesPerDay,
        public ?int $daysPerWeek,
        /** left, right, both or each_side */
        public ?string $side,
        public ?string $equipment,
        public ?string $notes,
        /** Homework shows in the patient portal; false is done in clinic only. */
        public bool $isHomework,
        /** Any of sets, reps, weight, duration, how often or side (ExportExerciseProgramAction::hasDose). */
        public bool $hasDose,
    ) {}

    public static function forRow(SessionExercise $row): self
    {
        $exercise = $row->exercise;

        return new self(
            id: EncryptedId::encode((int) $row->id),
            exerciseId: $exercise !== null ? EncryptedId::encode((int) $exercise->id) : null,
            name: (string) ($exercise->name ?? 'Exercise'),
            bodyArea: filled($exercise?->body_area) ? ExerciseBodyAreas::label((string) $exercise->body_area) : null,
            sets: $row->sets,
            reps: $row->reps,
            weight: $row->weight,
            durationSeconds: $row->duration_seconds,
            timesPerDay: $row->times_per_day,
            daysPerWeek: $row->days_per_week,
            side: $row->side?->value,
            equipment: $row->eequipment,
            notes: $row->notes,
            isHomework: (bool) $row->is_homework,
            hasDose: ExportExerciseProgramAction::hasDose($row),
        );
    }
}
