<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Exercises;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Presenters\ExerciseLibraryBatchPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Http\Data\Shared\NamedOptionData;
use App\Http\Data\Shared\OptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/exercise-library-import: the import's progress, the catalog and the library's exercises. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ExerciseLibraryImportData extends Data
{
    /**
     * @param  list<OptionData>  $bodyAreas
     * @param  list<OptionData>  $targetMuscles
     * @param  list<NamedOptionData>  $exercises
     */
    public function __construct(
        public ExerciseImportProgressData $progress,
        public array $bodyAreas,
        public array $targetMuscles,
        public array $exercises,
    ) {}

    /** @param  list<array{id: int, name: string}>  $exercises */
    public static function forBatch(?object $batch, array $exercises): self
    {
        return new self(
            progress: ExerciseImportProgressData::from(ExerciseLibraryBatchPresenter::progress($batch)),
            bodyAreas: OptionData::collect(ExerciseBodyAreas::options()),
            targetMuscles: OptionData::collect(ExerciseTargetMuscles::options()),
            exercises: array_map(static fn (array $row): NamedOptionData => new NamedOptionData(EncryptedId::encode((int) $row['id']), (string) $row['name']), $exercises),
        );
    }
}
