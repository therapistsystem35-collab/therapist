<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Requests;

/**
 * The lead file upload (preview) and the confirmation that names the previewed file by token.
 */
final class TherapistLeadImportRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function preview(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:xlsx',
                'max:'.max(1, (int) config('therapist_leads.import.max_file_kb', 5120)),
            ],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function confirm(): array
    {
        return [
            'token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{40}$/'],
            'file_name' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
