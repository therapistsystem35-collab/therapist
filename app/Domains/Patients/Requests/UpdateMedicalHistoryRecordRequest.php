<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

final class UpdateMedicalHistoryRecordRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function chronicRules(): array
    {
        return [
            'editForm_chronic_disease' => ['required', 'string', 'max:500'],
            'editForm_since' => ['nullable', 'date'],
            'editForm_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function allergyRules(): array
    {
        return [
            'editForm_allergies' => ['required', 'string', 'max:500'],
            'editForm_since' => ['nullable', 'date'],
            'editForm_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
