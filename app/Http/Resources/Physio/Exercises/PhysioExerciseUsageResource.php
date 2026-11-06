<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Exercises;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Physio session usage of one exercise across the therapist's own cases, with the patient and case filters.
 */
final class PhysioExerciseUsageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $result ListExerciseSessionUsageAction::execute() */
        $result = $this->resource;

        return [
            ...$result,
            'rows' => array_map(static function (array $row): array {
                $id = EncryptedId::encode((int) $row['session_exercise_id']);
                unset($row['session_exercise_id'], $row['session_id'], $row['injury_id'], $row['patient_user_id']);

                return [...$row, 'id' => $id];
            }, $result['rows']),
            'patient_filter_options' => array_map(static fn (array $option): array => [
                'id' => EncryptedId::encode((int) $option['user_id']),
                'label' => $option['label'],
            ], $result['patient_filter_options'] ?? []),
            'injury_filter_options' => array_map(static fn (array $option): array => [
                'id' => EncryptedId::encode((int) $option['injury_id']),
                'label' => $option['label'],
            ], $result['injury_filter_options'] ?? []),
        ];
    }
}
