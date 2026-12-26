<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

/** The typed confirmation of "Remove from list" on the physio patient profile. */
final class UnlinkPatientRules
{
    public const CONFIRMATION = 'DELETE';

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'confirm' => ['required', 'string', 'in:'.self::CONFIRMATION],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'confirm.required' => 'Type DELETE to remove this patient.',
            'confirm.string' => 'Type DELETE to remove this patient.',
            'confirm.in' => 'Type DELETE to remove this patient.',
        ];
    }
}
