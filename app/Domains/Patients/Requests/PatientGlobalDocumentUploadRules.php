<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Core\Storage\DocumentUploadRules;

/** Files added from the physio patient profile's global documents: `group` is `general` or an encrypted case id. */
final class PatientGlobalDocumentUploadRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'group' => ['required', 'string'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => DocumentUploadRules::file(required: false),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'group.required' => 'Pick a group, then add files.',
            ...DocumentUploadRules::fileMessages('files'),
            ...DocumentUploadRules::fileMessages('files.*'),
        ];
    }
}
