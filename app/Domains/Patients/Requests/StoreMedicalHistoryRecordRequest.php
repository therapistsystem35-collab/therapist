<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

final class StoreMedicalHistoryRecordRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function chronicRules(): array
    {
        return [
            'form_chronic_disease' => ['required', 'string', 'max:500'],
            'form_since' => ['nullable', 'date'],
            'form_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function allergyRules(): array
    {
        return [
            'form_allergies' => ['required', 'string', 'max:500'],
            'form_since' => ['nullable', 'date'],
            'form_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
