<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Requests;

final class UpdateCaseRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return array_merge(StoreCaseRequest::rules(), [
            'caseForm.discharge_summary' => ['nullable', 'string', 'max:5000'],
            'caseForm.status' => ['required', 'string', 'in:active,on_hold,closed'],
            'caseForm.end_date' => [
                'nullable',
                'date',
                'after_or_equal:caseForm.injury_date',
                'required_if:caseForm.status,closed',
                'prohibited_unless:caseForm.status,closed',
            ],
        ]);
    }
}
