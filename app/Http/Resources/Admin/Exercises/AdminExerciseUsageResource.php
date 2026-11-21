<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Exercises;

use App\Core\Support\EncryptedId;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin session usage of one exercise: patient id, therapist and date per row, plus the therapist filter.
 * `pagination` is lib/api/types.ts RangePageMeta plus the history cap.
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
        $page = $result['page'];
        unset($result['page'], $result['capped'], $result['full_total'], $result['patient_filter_options'], $result['injury_filter_options']);

        return [
            ...$result,
            'rows' => array_map(static fn (array $row): array => [
                'patient_user_id' => $row['patient_user_id'] ?? null,
                'therapist_name' => $row['therapist_name'],
                'date' => $row['date'],
            ], $result['rows']),
            'pagination' => [
                ...NumberedPageMeta::withRange($page),
                'capped' => $this->resource['capped'],
                'full_total' => $this->resource['full_total'],
            ],
            'therapist_filter_options' => array_map(static fn (array $option): array => [
                'id' => EncryptedId::encode((int) $option['user_id']),
                'label' => $option['label'],
            ], $result['therapist_filter_options'] ?? []),
        ];
    }
}
