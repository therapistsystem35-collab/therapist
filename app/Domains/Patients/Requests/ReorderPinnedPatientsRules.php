<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

/** The new order of the pinned rows on the physio patients list (EncryptedIds, top first). */
final class ReorderPinnedPatientsRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'string'],
        ];
    }
}
