<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Requests;

final class StoreCaseRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'caseForm.title' => ['required', 'string', 'max:255'],
            'caseForm.body_area' => ['required', 'string', 'max:100'],
            'caseForm.injury_type' => ['nullable', 'string', 'max:255'],
            'caseForm.severity' => ['nullable', 'in:mild,moderate,severe'],
            'caseForm.cause' => ['nullable', 'string', 'max:255'],
            'caseForm.injury_date' => ['nullable', 'date'],
            'caseForm.diagnose' => ['nullable', 'string', 'max:5000'],
            'caseForm.notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
