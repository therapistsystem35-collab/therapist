<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Exercises;

use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Http\Data\Shared\OptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The choice pickers of the physio exercise form and library filters. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ExerciseCatalogData extends Data
{
    /**
     * @param  list<OptionData>  $bodyAreas
     * @param  list<OptionData>  $targetMuscles
     * @param  list<OptionData>  $difficulties
     * @param  array<string, string>  $legacy  the exercise's off-catalog values, by column
     */
    public function __construct(
        public array $bodyAreas,
        public array $targetMuscles,
        public array $difficulties,
        public array $legacy,
        public string $notSpecified,
    ) {}

    /** @param  array<string, string>  $legacy */
    public static function build(array $legacy = []): self
    {
        return new self(
            bodyAreas: OptionData::collect(ExerciseBodyAreas::options()),
            targetMuscles: OptionData::collect(ExerciseTargetMuscles::options()),
            difficulties: OptionData::collect(ExerciseDifficultyLevels::options()),
            legacy: $legacy,
            notSpecified: ExerciseFormRules::NOT_SPECIFIED,
        );
    }
}
