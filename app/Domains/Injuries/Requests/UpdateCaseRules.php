<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Requests;

use App\Core\Storage\DocumentUploadRules;
use App\Domains\Injuries\Enums\CaseSeverity;
use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Models\Injury;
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
            'caseForm.status' => ['required', 'string', Rule::in(CaseStatus::values())],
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
     * Case detail "Edit Referral" modal: referral source + reason for referral,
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
     * Case detail notes modal.
     *
     * @return array<string, mixed>
     */
    public static function detailNotesRules(): array
    {
        return ['caseFieldEdit_notes' => self::notesRule()];
    }

    /**
     * @return array<string, string>
     */
    public static function detailNotesMessages(): array
    {
        return ['caseFieldEdit_notes.max' => 'Notes cannot exceed 5,000 characters.'];
    }

    /**
     * Case detail discharge summary modal.
     *
     * @return array<string, mixed>
     */
    public static function detailDischargeRules(): array
    {
        return ['caseFieldEdit_discharge_summary' => self::dischargeSummaryRule()];
    }

    /**
     * @return array<string, string>
     */
    public static function detailDischargeMessages(): array
    {
        return ['caseFieldEdit_discharge_summary.max' => 'Discharge summary cannot exceed 5,000 characters.'];
    }

    /**
     * Case detail close modal: the end date may not be before the case start.
     *
     * @return array<string, mixed>
     */
    public static function closeRules(Injury $case): array
    {
        $rules = ['required', 'date'];
        if ($case->injury_date !== null) {
            $rules[] = 'after_or_equal:'.$case->injury_date->format('Y-m-d');
        }

        return ['closeCaseForm_end_date' => $rules];
    }

    /**
     * @return array<string, string>
     */
    public static function closeMessages(): array
    {
        return [
            'closeCaseForm_end_date.required' => 'End date is required when closing a case.',
            'closeCaseForm_end_date.after_or_equal' => 'End date cannot be before the case start date.',
        ];
    }

    /**
     * Case detail pain map: the full list of points replaces the saved one.
     *
     * @return array<string, mixed>
     */
    public static function painMapRules(): array
    {
        return [
            'points' => ['present', 'array'],
            'points.*.x' => ['required', 'numeric'],
            'points.*.y' => ['required', 'numeric'],
            'points.*.severity' => ['required', 'string'],
        ];
    }

    /**
     * Case documents upload.
     *
     * @return array<string, mixed>
     */
    public static function documentUploadRules(): array
    {
        return [
            'caseUploadFile' => DocumentUploadRules::file(),
            'caseUploadCategory' => DocumentUploadRules::category(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function documentUploadMessages(): array
    {
        return [
            ...DocumentUploadRules::fileMessages('caseUploadFile'),
            ...DocumentUploadRules::categoryMessages('caseUploadCategory'),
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
            "{$prefix}_status" => ['required', 'string', Rule::in(CaseStatus::openValues())],
            "{$prefix}_severity" => ['nullable', 'string', Rule::in(CaseSeverity::values())],
            "{$prefix}_body_area" => ['required', 'string', 'max:100', Rule::in(CaseBodyAreas::values())],
        ];
    }
}
