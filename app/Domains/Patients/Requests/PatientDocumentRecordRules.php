<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Core\Storage\DocumentUploadRules;

final class PatientDocumentRecordRules
{
    public const FILE_NAME_MAX_LENGTH = 200;

    /** @var list<string> */
    public const CATEGORIES = DocumentUploadRules::CATEGORIES;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function uploadRules(): array
    {
        return [
            'uploadFile' => DocumentUploadRules::file(),
            'uploadCategory' => DocumentUploadRules::category(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function uploadMessages(): array
    {
        return [
            ...DocumentUploadRules::fileMessages('uploadFile'),
            ...DocumentUploadRules::categoryMessages('uploadCategory'),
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
            'editCategory' => DocumentUploadRules::category(),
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
            ...DocumentUploadRules::categoryMessages('editCategory'),
        ];
    }
}
