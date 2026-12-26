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
            'title' => ['required', 'string', 'max:255'],
            'body_area' => ['required', 'string', 'max:100', Rule::in(CaseBodyAreas::values())],
            'injury_type' => ['nullable', 'string', 'max:255'],
            'severity' => ['nullable', Rule::in(CaseSeverity::values())],
            'cause' => ['nullable', 'string', 'max:255'],
            'injury_date' => ['required', 'date', 'before_or_equal:today'],
            'diagnose' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'string', Rule::in(CaseStatus::openValues())],
        ];
    }
}
