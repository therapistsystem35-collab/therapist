<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Requests;

use App\Core\AgenticAi\Models\CaseAgentBriefLimit;

final class UpdateCaseAgentBriefLimitRules
{
    /**
     * The admin API field `request_limit`; it may not drop below the requests already used.
     *
     * @return array<string, list<string>>
     */
    public static function rules(int $minLimit): array
    {
        return [
            'request_limit' => [
                'required',
                'integer',
                'min:'.max(1, $minLimit),
                'max:'.CaseAgentBriefLimit::MAX_LIMIT,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(int $minLimit): array
    {
        $floor = max(1, $minLimit);

        return [
            'request_limit.required' => 'Enter a request limit.',
            'request_limit.integer' => 'Limit must be a whole number.',
            'request_limit.min' => $floor > 1
                ? 'Limit cannot be below the '.$floor.' requests already used.'
                : 'Limit must be at least 1.',
            'request_limit.max' => 'Limit must not exceed '.CaseAgentBriefLimit::MAX_LIMIT.'.',
        ];
    }
}
