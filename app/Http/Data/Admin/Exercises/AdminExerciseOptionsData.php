<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Exercises;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Http\Data\Admin\CaseBriefLimits\EligibleTherapistData;
use App\Http\Data\Shared\OptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/exercises/options: the exercise form's pickers (an off-catalog value is kept as its own choice). */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminExerciseOptionsData extends Data
{
    /**
     * @param  list<EligibleTherapistData>  $therapists
     * @param  list<OptionData>  $bodyAreas
     * @param  list<OptionData>  $difficulties
     * @param  list<OptionData>  $targetMuscles
     */
    public function __construct(
        public array $therapists,
        public array $bodyAreas,
        public array $difficulties,
        public array $targetMuscles,
        public string $notSpecified,
    ) {}

    /**
     * @param  list<array{user_id: int, label: string}>  $therapists
     * @param  array{body_area?: mixed, difficulety_klevel?: mixed, target_munscle?: mixed}  $extras  the exercise's own values
     */
    public static function forTherapists(array $therapists, array $extras = []): self
    {
        return new self(
            therapists: self::therapists($therapists),
            bodyAreas: self::choices(ExerciseBodyAreas::class, $extras['body_area'] ?? null),
            difficulties: self::choices(ExerciseDifficultyLevels::class, $extras['difficulety_klevel'] ?? null),
            targetMuscles: self::choices(ExerciseTargetMuscles::class, $extras['target_munscle'] ?? null),
            notSpecified: ExerciseFormRules::NOT_SPECIFIED,
        );
    }

    /**
     * @param  list<array{user_id: int, label: string}>  $therapists
     * @return list<EligibleTherapistData>
     */
    public static function therapists(array $therapists): array
    {
        return array_map(static fn (array $row): EligibleTherapistData => new EligibleTherapistData(EncryptedId::encode((int) $row['user_id']), (string) $row['label']), $therapists);
    }

    /**
     * @param  class-string<ExerciseBodyAreas|ExerciseDifficultyLevels|ExerciseTargetMuscles>  $catalog
     * @return list<OptionData>
     */
    private static function choices(string $catalog, mixed $extra): array
    {
        $preset = array_flip($catalog::values());
        $text = trim((string) ($extra ?? ''));

        return array_map(
            static fn (string $value): OptionData => new OptionData($value, isset($preset[$value]) ? $catalog::label($value) : $value),
            $catalog::mergeWithExtras($text !== '' ? [$text] : []),
        );
    }
}
