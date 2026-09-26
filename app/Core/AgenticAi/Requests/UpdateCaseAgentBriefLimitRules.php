<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Requests;

use App\Core\AgenticAi\Models\CaseAgentBriefLimit;

final class UpdateCaseAgentBriefLimitRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(int $minLimit): array
    {
        $floor = max(1, $minLimit);

        return [
            'editData.requestLimit' => [
                'required',
                'integer',
                'min:'.$floor,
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
            'editData.requestLimit.required' => 'Enter a request limit.',
            'editData.requestLimit.integer' => 'Limit must be a whole number.',
            'editData.requestLimit.min' => $floor > 1
                ? 'Limit cannot be below the '.$floor.' requests already used.'
                : 'Limit must be at least 1.',
            'editData.requestLimit.max' => 'Limit must not exceed '.CaseAgentBriefLimit::MAX_LIMIT.'.',
        ];
    }
}
