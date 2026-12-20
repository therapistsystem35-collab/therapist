<?php

declare(strict_types=1);

namespace App\Http\Resources\Exercises;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One exercise card of the admin or physio library: an ExerciseLibraryRowPresenter array with its id
 * encrypted and the owner id and session count left out.
 */
final class ExerciseCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        return self::card($row);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function card(array $row): array
    {
        $id = EncryptedId::encode((int) $row['id']);
        unset($row['id'], $row['user_id'], $row['session_exercise_count']);

        return [...$row, 'id' => $id];
    }
}
