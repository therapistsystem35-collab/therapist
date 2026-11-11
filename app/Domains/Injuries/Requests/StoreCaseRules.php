<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Requests;

use App\Domains\Injuries\Enums\CaseSeverity;
use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Support\CaseBodyAreas;
use Illuminate\Validation\Rule;

final class StoreCaseRules
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'caseForm.title' => ['required', 'string', 'max:255'],
            'caseForm.body_area' => ['required', 'string', 'max:100', Rule::in(CaseBodyAreas::values())],
            'caseForm.injury_type' => ['nullable', 'string', 'max:255'],
            'caseForm.severity' => ['nullable', Rule::in(CaseSeverity::values())],
            'caseForm.cause' => ['nullable', 'string', 'max:255'],
            'caseForm.injury_date' => ['required', 'date', 'before_or_equal:today'],
            'caseForm.diagnose' => ['nullable', 'string', 'max:5000'],
            'caseForm.notes' => ['nullable', 'string', 'max:5000'],
            'caseForm.status' => ['required', 'string', Rule::in(CaseStatus::openValues())],
        ];
    }
}
