<?php

declare(strict_types=1);

namespace App\Core\Storage;

use Illuminate\Validation\Rule;

/**
 * The one document upload constraint (patient records, case documents, exercise attachments):
 * PDF or image, at most 20 MB, with the same messages everywhere. Field names stay per form.
 */
final class DocumentUploadRules
{
    public const string MIMES = 'pdf,jpg,jpeg,png,webp';

    public const int MAX_KB = 20480;

    /** @var list<string> */
    public const array CATEGORIES = [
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
     * @return list<string>
     */
    public static function file(bool $required = true): array
    {
        return [...($required ? ['required'] : []), 'file', 'mimes:'.self::MIMES, 'max:'.self::MAX_KB];
    }

    /**
     * @return list<mixed>
     */
    public static function category(): array
    {
        return ['nullable', 'string', 'max:100', Rule::in(self::CATEGORIES)];
    }

    /**
     * @return array<string, string>
     */
    public static function fileMessages(string $field): array
    {
        return [
            $field.'.required' => 'Please choose a file to upload.',
            $field.'.mimes' => 'Only PDF, JPG, PNG, and WebP files are allowed.',
            $field.'.max' => 'File size may not exceed 20 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function categoryMessages(string $field): array
    {
        return [$field.'.in' => 'Please select a valid category.'];
    }
}
