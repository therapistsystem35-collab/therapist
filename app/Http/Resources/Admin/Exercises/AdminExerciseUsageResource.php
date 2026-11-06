<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Exercises;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin session usage of one exercise: therapist and date per row, plus the therapist filter.
 */
final class AdminExerciseUsageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $result ListExerciseSessionUsageAction::execute() */
        $result = $this->resource;
        unset($result['patient_filter_options'], $result['injury_filter_options']);

        return [
            ...$result,
            'rows' => array_map(static fn (array $row): array => [
                'therapist_name' => $row['therapist_name'],
                'date' => $row['date'],
            ], $result['rows']),
            'therapist_filter_options' => array_map(static fn (array $option): array => [
                'id' => EncryptedId::encode((int) $option['user_id']),
                'label' => $option['label'],
            ], $result['therapist_filter_options'] ?? []),
        ];
    }
}
