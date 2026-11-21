<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Exercises;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Presenters\ExerciseLibraryBatchPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The admin library import page: the running batch, the wipe filters and the delete-by-name picker.
 */
final class ExerciseLibraryImportResource extends JsonResource
{
    /**
     * @param  list<array{id: int, name: string}>  $exercises  ExerciseRepository::searchForAdminWipePicker()
     */
    public function __construct(private readonly ?object $batch, array $exercises)
    {
        parent::__construct($exercises);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var list<array{id: int, name: string}> $exercises */
        $exercises = $this->resource;

        return [
            'progress' => ExerciseLibraryBatchPresenter::progress($this->batch),
            'body_areas' => ExerciseBodyAreas::options(),
            'target_muscles' => ExerciseTargetMuscles::options(),
            'exercises' => array_map(static fn (array $row): array => [
                'id' => EncryptedId::encode((int) $row['id']),
                'name' => $row['name'],
            ], $exercises),
        ];
    }
}
