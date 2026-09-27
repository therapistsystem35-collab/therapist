<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use Illuminate\Validation\Rule;

final class PatientDocumentRecordRules
{
    public const FILE_NAME_MAX_LENGTH = 200;

    public const MAX_FILE_SIZE_KB = 20480;

    public const ALLOWED_MIMES = 'pdf,jpg,jpeg,png,webp';

    /** @var list<string> */
    public const CATEGORIES = [
        'X-ray',
        'MRI / CT scan',
        'Lab result',
        'Referral letter',
        'Insurance document',
        'Consent form',
        'Progress report',
        'Other',
    ];

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function uploadRules(): array
    {
        return [
            'uploadFile' => ['required', 'file', 'mimes:'.self::ALLOWED_MIMES, 'max:'.self::MAX_FILE_SIZE_KB],
            'uploadCategory' => ['nullable', 'string', 'max:100', Rule::in(self::CATEGORIES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function uploadMessages(): array
    {
        return [
            'uploadFile.required' => 'Please choose a file to upload.',
            'uploadFile.mimes' => 'Only PDF, JPG, PNG, and WEBP files are allowed.',
            'uploadFile.max' => 'File size may not exceed 20MB.',
            'uploadCategory.in' => 'Please select a valid category.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function editRules(): array
    {
        return [
            'editFileName' => [
                'required',
                'string',
                'min:1',
                'max:'.self::FILE_NAME_MAX_LENGTH,
                'regex:/^[^\/\\\\.]+$/',
            ],
            'editCategory' => [
                'nullable',
                'string',
                'max:100',
                Rule::in(self::CATEGORIES),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function editMessages(): array
    {
        return [
            'editFileName.required' => 'File name cannot be empty.',
            'editFileName.max' => 'File name may not exceed '.self::FILE_NAME_MAX_LENGTH.' characters.',
            'editFileName.regex' => 'File name contains invalid characters.',
            'editCategory.in' => 'Please select a valid category.',
        ];
    }
}
