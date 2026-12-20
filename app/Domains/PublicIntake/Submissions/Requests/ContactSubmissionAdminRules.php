<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Requests;

/**
 * The admin contact submissions table query.
 */
final class ContactSubmissionAdminRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function list(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
            'date_preset' => ['sometimes', 'string', 'in:all,last_7,last_30,last_90,custom'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'enquiry_type' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
