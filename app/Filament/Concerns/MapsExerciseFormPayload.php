<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\ExercisePayloadNormalizer;

/**
 * Shared exercise form payload helpers for Admin + Physio write stacks.
 */
trait MapsExerciseFormPayload
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function normalizeExerciseFormPayload(array $payload, bool $mapChoicesToNull = false): array
    {
        return ExercisePayloadNormalizer::normalize($payload, mapChoicesToNull: $mapChoicesToNull);
    }

    /**
     * Clinical fields shared by Admin + Physio create/edit drafts.
     *
     * @param  array<string, mixed>  $row
     * @return array{
     *     name: string,
     *     desc: string,
     *     instructions: string,
     *     video_url: string,
     *     target_munscle: string,
     *     body_area: string,
     *     difficulety_klevel: string,
     *     equipment_needed: string
     * }
     */
    protected function clinicalFieldsFromLibraryRow(array $row, bool $useNotSpecifiedPlaceholder = true): array
    {
        $notSpecified = ExerciseFormRules::NOT_SPECIFIED;

        $selectOrPlaceholder = static function (?string $value) use ($notSpecified, $useNotSpecifiedPlaceholder): string {
            $trimmed = trim((string) ($value ?? ''));
            if ($trimmed !== '') {
                return $trimmed;
            }

            return $useNotSpecifiedPlaceholder ? $notSpecified : '';
        };

        return [
            'name' => (string) ($row['name'] ?? ''),
            'desc' => (string) ($row['desc'] ?? ''),
            'instructions' => (string) ($row['instructions'] ?? ''),
            'video_url' => (string) ($row['video_url'] ?? ''),
            'target_munscle' => $selectOrPlaceholder(isset($row['target_munscle']) ? (string) $row['target_munscle'] : null),
            'body_area' => $selectOrPlaceholder(isset($row['body_area']) ? (string) $row['body_area'] : null),
            'difficulety_klevel' => $selectOrPlaceholder(isset($row['difficulety_klevel']) ? (string) $row['difficulety_klevel'] : null),
            'equipment_needed' => (string) ($row['equipment_needed'] ?? ''),
        ];
    }

    /**
     * @return array{
     *     name: string,
     *     desc: string,
     *     instructions: string,
     *     video_url: string,
     *     target_munscle: string,
     *     body_area: string,
     *     difficulety_klevel: string,
     *     equipment_needed: string
     * }
     */
    protected function defaultClinicalExerciseFormData(): array
    {
        $notSpecified = ExerciseFormRules::NOT_SPECIFIED;

        return [
            'name' => '',
            'desc' => '',
            'instructions' => '',
            'video_url' => '',
            'target_munscle' => $notSpecified,
            'body_area' => $notSpecified,
            'difficulety_klevel' => $notSpecified,
            'equipment_needed' => '',
        ];
    }

    /**
     * @return array<string, int|string>
     */
    protected function exerciseFormLimitsForView(): array
    {
        return ExerciseFormRules::limitsForView();
    }
}
