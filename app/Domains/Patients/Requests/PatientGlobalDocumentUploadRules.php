<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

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
            'files.*' => ['file', 'mimes:'.PatientDocumentRecordRules::ALLOWED_MIMES, 'max:'.PatientDocumentRecordRules::MAX_FILE_SIZE_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'group.required' => 'Pick a group, then add files.',
            'files.required' => 'Please choose a file to upload.',
            'files.*.mimes' => 'Only PDF, JPG, PNG, and WEBP files are allowed.',
            'files.*.max' => 'File size may not exceed 20MB.',
        ];
    }
}
