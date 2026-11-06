<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Requests;

use App\Core\AgenticAi\Models\CaseAgentBriefLimit;

/**
 * The admin "Add case brief access" form: an encrypted therapist user id and the request limit.
 */
final class CreateCaseAgentBriefLimitRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'therapist_id' => ['required', 'string'],
            'request_limit' => ['required', 'integer', 'min:1', 'max:'.CaseAgentBriefLimit::MAX_LIMIT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'therapist_id.required' => 'Select a therapist.',
            'request_limit.required' => 'Enter a request limit.',
            'request_limit.integer' => 'Limit must be a whole number.',
            'request_limit.min' => 'Limit must be at least 1.',
            'request_limit.max' => 'Limit must not exceed '.CaseAgentBriefLimit::MAX_LIMIT.'.',
        ];
    }
}
