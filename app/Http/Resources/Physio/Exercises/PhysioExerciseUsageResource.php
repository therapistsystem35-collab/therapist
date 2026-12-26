<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Exercises;

use App\Core\Support\EncryptedId;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Physio session usage of one exercise across the therapist's own cases, with the patient and case filters.
 * `pagination` is lib/api/types.ts RangePageMeta plus the history cap.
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
        $page = $result['page'];
        unset($result['page'], $result['capped'], $result['full_total']);

        return [
            ...$result,
            'rows' => array_map(static function (array $row): array {
                $id = EncryptedId::encode((int) $row['session_exercise_id']);
                unset($row['session_exercise_id'], $row['session_id'], $row['injury_id'], $row['patient_user_id']);

                return [...$row, 'id' => $id];
            }, $result['rows']),
            'pagination' => [
                ...NumberedPageMeta::withRange($page),
                'capped' => $this->resource['capped'],
                'full_total' => $this->resource['full_total'],
            ],
            'patient_filter_options' => array_map(fn (array $option): array => [
                'id' => self::optionId($request, 'patient_id', (int) $option['user_id']),
                'label' => $option['label'],
            ], $result['patient_filter_options'] ?? []),
            'injury_filter_options' => array_map(fn (array $option): array => [
                'id' => self::optionId($request, 'injury_id', (int) $option['injury_id']),
                'label' => $option['label'],
            ], $result['injury_filter_options'] ?? []),
        ];
    }

    /** The token the page filtered by when it decodes to this id: EncryptedId is not deterministic, and the select compares strings. */
    private static function optionId(Request $request, string $param, int $id): string
    {
        $sent = $request->query($param);

        return is_string($sent) && EncryptedId::tryDecode($sent) === $id ? $sent : EncryptedId::encode($id);
    }
}
