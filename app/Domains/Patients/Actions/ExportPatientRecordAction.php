<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Pdf\PdfRenderer;
use App\Domains\Exports\Support\PatientRecordExportLimits;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientRecordPrintProps;
use App\Domains\Templates\Models\FormEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Render the full patient record as PDF bytes (resources/js/print/PatientRecord.tsx), in English.
 *
 * The list of sections is controlled by the caller — any subset of:
 *  personal_info, referral, medications, medical_history,
 *  surgical_history, rehabilitation, cases, notes.
 *
 * Hydration is section-aware and soft-capped ({@see PatientRecordExportLimits}).
 * Oversized graphs truncate; the PDF still generates (fail-soft).
 *
 * Authorization is the caller's responsibility. This action assumes the
 * therapist owns the patient.
 */
class ExportPatientRecordAction
{
    public function __construct(
        private readonly PdfRenderer $pdfRenderer,
        private readonly PatientRecordPrintProps $printProps,
    ) {}

    /**
     * @param  array<int, string>  $sections
     */
    public function execute(Patient $patient, array $sections, ?string $generatedBy = null): string
    {
        $data = $this->buildViewData($patient, $sections, $generatedBy);

        return $this->pdfRenderer->render('patient-record', $this->printProps->from($data), 'en');
    }

    /**
     * @param  array<int, string>  $sections
     * @return array{
     *     patient: Patient,
     *     sections: array<int, string>,
     *     medications: Collection,
     *     medicalHistory: Collection,
     *     surgicalHistory: Collection,
     *     rehabilitation: Collection,
     *     cases: Collection,
     *     formEntries: Collection,
     *     generatedBy: string|null,
     *     truncation: array{
     *         cases: bool,
     *         notes_form_entries: bool,
     *         medications: bool,
     *         medical_history: bool,
     *         surgical_history: bool,
     *         rehabilitation: bool,
     *     }
     * }
     */
    public function buildViewData(Patient $patient, array $sections, ?string $generatedBy = null): array
    {
        // Fresh row so callers (e.g. therapist ZIP) keep their own relation graph.
        $record = Patient::query()->findOrFail((int) $patient->id);
        $record->loadMissing('user');

        $wanted = array_fill_keys($sections, true);
        $truncation = [
            'cases' => false,
            'notes_form_entries' => false,
            'medications' => false,
            'medical_history' => false,
            'surgical_history' => false,
            'rehabilitation' => false,
        ];

        $medications = collect();
        if (isset($wanted['medications'])) {
            [$medications, $truncation['medications']] = $this->takeBounded(
                $record->medicationHistory()
                    ->orderByDesc('start_date')
                    ->orderByDesc('id'),
                PatientRecordExportLimits::MAX_HISTORY_ROWS,
            );
        }

        $medicalHistory = collect();
        if (isset($wanted['medical_history'])) {
            [$medicalHistory, $truncation['medical_history']] = $this->takeBounded(
                $record->medicalHistory()->orderByDesc('id'),
                PatientRecordExportLimits::MAX_HISTORY_ROWS,
            );
        }

        $surgicalHistory = collect();
        if (isset($wanted['surgical_history'])) {
            [$surgicalHistory, $truncation['surgical_history']] = $this->takeBounded(
                $record->surgicalHistory()
                    ->orderByDesc('surgery_date')
                    ->orderByDesc('id'),
                PatientRecordExportLimits::MAX_HISTORY_ROWS,
            );
        }

        $rehabilitation = collect();
        if (isset($wanted['rehabilitation'])) {
            [$rehabilitation, $truncation['rehabilitation']] = $this->takeBounded(
                $record->previousRehabilation()->orderByDesc('id'),
                PatientRecordExportLimits::MAX_HISTORY_ROWS,
            );
        }

        $cases = collect();
        if (isset($wanted['cases'])) {
            [$cases, $truncation['cases']] = $this->loadCasesGraph($record);
        }

        $formEntries = collect();
        if (isset($wanted['notes'])) {
            [$formEntries, $truncation['notes_form_entries']] = $this->loadNotesFormEntries($record);
        }

        return [
            'patient' => $record,
            'sections' => $sections,
            'medications' => $medications,
            'medicalHistory' => $medicalHistory,
            'surgicalHistory' => $surgicalHistory,
            'rehabilitation' => $rehabilitation,
            'cases' => $cases,
            'formEntries' => $formEntries,
            'generatedBy' => $generatedBy,
            'truncation' => $truncation,
        ];
    }

    /**
     * @param  Builder|Relation  $query
     * @return array{0: EloquentCollection, 1: bool}
     */
    private function takeBounded(mixed $query, int $limit): array
    {
        $rows = $query->limit($limit + 1)->get();
        $truncated = $rows->count() > $limit;

        if ($truncated) {
            /** @var EloquentCollection $bounded */
            $bounded = $rows->take($limit)->values();

            return [$bounded, true];
        }

        return [$rows, false];
    }

    /**
     * @return array{0: EloquentCollection, 1: bool}
     */
    private function loadCasesGraph(Patient $patient): array
    {
        $caseLimit = PatientRecordExportLimits::MAX_CASES;

        [$cases, $truncated] = $this->takeBounded(
            $patient->injuries()
                ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
                ->orderByDesc('id'),
            $caseLimit,
        );

        foreach ($cases as $case) {
            $case->load([
                'workoutSessions' => static function ($query): void {
                    $query->orderBy('session_date')
                        ->orderBy('id')
                        ->limit(PatientRecordExportLimits::MAX_SESSIONS_PER_CASE);
                },
                'workoutSessions.sessionExercises.exercise',
                'formEntries' => static function ($query): void {
                    $query->with(['template', 'answers.templateField'])
                        ->limit(PatientRecordExportLimits::MAX_FORM_ENTRIES_PER_CASE);
                },
                'lifestyles',
                'psychologicalRecords',
                'documents' => static function ($query): void {
                    $query->limit(PatientRecordExportLimits::MAX_DOCUMENTS_PER_CASE);
                },
            ]);
        }

        return [$cases, $truncated];
    }

    /**
     * @return array{0: EloquentCollection, 1: bool}
     */
    private function loadNotesFormEntries(Patient $patient): array
    {
        return $this->takeBounded(
            FormEntry::query()
                ->where('patient_user_id', $patient->user_id)
                ->with(['template', 'answers.templateField', 'injury', 'session'])
                ->orderByDesc('filled_at')
                ->orderByDesc('id'),
            PatientRecordExportLimits::MAX_FORM_ENTRIES_NOTES,
        );
    }
}
