<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Requests;

use App\Domains\Injuries\Support\CaseBodyAreas;
use Illuminate\Validation\Rule;

final class UpdateCaseRules
{
    /**
     * List / create-edit modal (`caseForm.*` wire paths).
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return array_merge(StoreCaseRules::rules(), [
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

    /**
     * @return list<string>
     */
    public static function notesRule(): array
    {
        return ['nullable', 'string', 'max:5000'];
    }

    /**
     * @return list<string>
     */
    public static function dischargeSummaryRule(): array
    {
        return ['nullable', 'string', 'max:5000'];
    }

    /**
     * Case detail "Edit Referral" modal — referral source + reason for referral,
     * stored per case on `injuries`.
     *
     * @return array<string, list<string>>
     */
    public static function detailReferralRules(string $prefix = 'caseReferralEdit'): array
    {
        return [
            "{$prefix}_reffered_by" => ['nullable', 'string', 'max:255'],
            "{$prefix}_referred_date" => ['nullable', 'date', 'before_or_equal:today'],
            "{$prefix}_note" => ['nullable', 'string', 'max:5000'],
            "{$prefix}_pmh" => ['nullable', 'string', 'max:5000'],
            "{$prefix}_family_history" => ['nullable', 'string', 'max:5000'],
            "{$prefix}_general_health_status" => ['nullable', 'string', 'max:5000'],
            "{$prefix}_referral_medication" => ['nullable', 'string', 'max:5000'],
            "{$prefix}_diagnosis" => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Case detail "edit case info" modal — open cases only (no closed / end_date here).
     *
     * @return array<string, mixed>
     */
    public static function detailEditRules(string $prefix = 'caseEdit'): array
    {
        return [
            "{$prefix}_diagnose" => ['nullable', 'string', 'max:5000'],
            "{$prefix}_injury_type" => ['nullable', 'string', 'max:255'],
            "{$prefix}_cause" => ['nullable', 'string', 'max:255'],
            "{$prefix}_notes" => ['nullable', 'string', 'max:5000'],
            "{$prefix}_discharge_summary" => ['nullable', 'string', 'max:5000'],
            "{$prefix}_status" => ['required', 'string', Rule::in(['active', 'on_hold'])],
            "{$prefix}_severity" => ['nullable', 'string', Rule::in(['mild', 'moderate', 'severe'])],
            "{$prefix}_body_area" => ['required', 'string', 'max:100', Rule::in(CaseBodyAreas::values())],
        ];
    }
}
