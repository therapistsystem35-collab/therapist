<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Exercises;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseJsonCatalog;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The pickers of the admin exercise form as `{value, label}` lists (like the physio catalog). `$extras` keeps
 * a stored value that is not in its catalog selectable.
 */
final class AdminExerciseOptionsResource extends JsonResource
{
    /**
     * @param  list<array{user_id: int, label: string}>  $therapists  TherapistUserSelectRepository::allTherapistsForAdminSelectOrderedByLabel()
     * @param  array{body_area?: string|null, difficulety_klevel?: string|null, target_munscle?: string|null}  $extras
     */
    public function __construct(array $therapists, private readonly array $extras = [])
    {
        parent::__construct($therapists);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var list<array{user_id: int, label: string}> $therapists */
        $therapists = $this->resource;

        return [
            'therapists' => self::therapists($therapists),
            'body_areas' => self::choices(ExerciseBodyAreas::class, $this->extras['body_area'] ?? null),
            'difficulties' => self::choices(ExerciseDifficultyLevels::class, $this->extras['difficulety_klevel'] ?? null),
            'target_muscles' => self::choices(ExerciseTargetMuscles::class, $this->extras['target_munscle'] ?? null),
            'not_specified' => ExerciseFormRules::NOT_SPECIFIED,
        ];
    }

    /**
     * The catalog values with their labels, plus a stored off-catalog value labelled as typed.
     *
     * @param  class-string<ExerciseJsonCatalog>  $catalog
     * @return list<array{value: string, label: string}>
     */
    private static function choices(string $catalog, mixed $extra): array
    {
        $preset = array_flip($catalog::values());

        return array_map(
            static fn (string $value): array => [
                'value' => $value,
                'label' => isset($preset[$value]) ? $catalog::label($value) : $value,
            ],
            $catalog::mergeWithExtras(self::extra($extra)),
        );
    }

    /**
     * @param  list<array{user_id: int, label: string}>  $therapists
     * @return list<array{id: string, label: string}>
     */
    public static function therapists(array $therapists): array
    {
        return array_map(static fn (array $row): array => [
            'id' => EncryptedId::encode((int) $row['user_id']),
            'label' => (string) $row['label'],
        ], $therapists);
    }

    /**
     * @return list<string>
     */
    private static function extra(mixed $value): array
    {
        $text = trim((string) ($value ?? ''));

        return $text !== '' ? [$text] : [];
    }
}
