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
     * List / create-edit modal.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return array_merge(StoreCaseRules::rules(), [
            'discharge_summary' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'string', Rule::in(CaseStatus::values())],
            'end_date' => [
                'nullable',
                'date',
                'after_or_equal:injury_date',
                'required_if:status,closed',
                'prohibited_unless:status,closed',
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
    public static function detailReferralRules(): array
    {
        return [
            'reffered_by' => ['nullable', 'string', 'max:255'],
            'referred_date' => ['nullable', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:5000'],
            'pmh' => ['nullable', 'string', 'max:5000'],
            'family_history' => ['nullable', 'string', 'max:5000'],
            'general_health_status' => ['nullable', 'string', 'max:5000'],
            'referral_medication' => ['nullable', 'string', 'max:5000'],
            'diagnosis' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Case detail notes modal.
     *
     * @return array<string, mixed>
     */
    public static function detailNotesRules(): array
    {
        return ['notes' => self::notesRule()];
    }

    /**
     * @return array<string, string>
     */
    public static function detailNotesMessages(): array
    {
        return ['notes.max' => 'Notes cannot exceed 5,000 characters.'];
    }

    /**
     * Case detail discharge summary modal.
     *
     * @return array<string, mixed>
     */
    public static function detailDischargeRules(): array
    {
        return ['discharge_summary' => self::dischargeSummaryRule()];
    }

    /**
     * @return array<string, string>
     */
    public static function detailDischargeMessages(): array
    {
        return ['discharge_summary.max' => 'Discharge summary cannot exceed 5,000 characters.'];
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

        return ['end_date' => $rules];
    }

    /**
     * @return array<string, string>
     */
    public static function closeMessages(): array
    {
        return [
            'end_date.required' => 'End date is required when closing a case.',
            'end_date.after_or_equal' => 'End date cannot be before the case start date.',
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
            'file' => DocumentUploadRules::file(),
            'category' => DocumentUploadRules::category(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function documentUploadMessages(): array
    {
        return [
            ...DocumentUploadRules::fileMessages('file'),
            ...DocumentUploadRules::categoryMessages('category'),
        ];
    }

    /**
     * Case detail "edit case info" modal — open cases only (no closed / end_date here). Title and start date follow
     * the create/edit rules when sent; the clinical summary modal shares the form and sends them too.
     *
     * @return array<string, mixed>
     */
    public static function detailEditRules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'injury_date' => ['sometimes', 'required', 'date', 'before_or_equal:today'],
            'diagnose' => ['nullable', 'string', 'max:5000'],
            'injury_type' => ['nullable', 'string', 'max:255'],
            'cause' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'discharge_summary' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'string', Rule::in(CaseStatus::openValues())],
            'severity' => ['nullable', 'string', Rule::in(CaseSeverity::values())],
            'body_area' => ['required', 'string', 'max:100', Rule::in(CaseBodyAreas::values())],
        ];
    }
}
