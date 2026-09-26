<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Requests;

use App\Core\AgenticAi\Models\CaseAgentBriefLimit;

final class StoreCaseAgentBriefLimitRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'createData.therapistId' => ['required', 'string'],
            'createData.requestLimit' => [
                'required',
                'integer',
                'min:1',
                'max:'.CaseAgentBriefLimit::MAX_LIMIT,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'createData.therapistId.required' => 'Select a therapist.',
            'createData.requestLimit.required' => 'Enter a request limit.',
            'createData.requestLimit.integer' => 'Limit must be a whole number.',
            'createData.requestLimit.min' => 'Limit must be at least 1.',
            'createData.requestLimit.max' => 'Limit must not exceed '.CaseAgentBriefLimit::MAX_LIMIT.'.',
        ];
    }
}
