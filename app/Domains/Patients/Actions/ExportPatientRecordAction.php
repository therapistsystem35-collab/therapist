<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Domains\Patients\Models\Patient;
use App\Domains\Templates\Models\FormEntry;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * Render the full patient record as a downloadable PDF.
 *
 * The list of sections is controlled by the caller — any subset of:
 *  personal_info, referral, medications, medical_history,
 *  surgical_history, rehabilitation, cases, notes.
 *
 * Authorization is the caller's responsibility. This action assumes the
 * therapist owns the patient.
 */
class ExportPatientRecordAction
{
    /**
     * @param  array<int, string>  $sections
     */
    public function execute(Patient $patient, array $sections, ?string $generatedBy = null): DomPdf
    {
        $patient->load([
            'user',
            'medicationHistory' => static function ($query): void {
                $query->orderByDesc('start_date')->orderByDesc('id');
            },
            'medicalHistory' => static function ($query): void {
                $query->orderByDesc('id');
            },
            'surgicalHistory' => static function ($query): void {
                $query->orderByDesc('surgery_date')->orderByDesc('id');
            },
            'previousRehabilation' => static function ($query): void {
                $query->orderByDesc('id');
            },
            'injuries' => static function ($query): void {
                $query->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
                    ->orderByDesc('id');
            },
            'injuries.workoutSessions' => static function ($query): void {
                $query->orderBy('session_date')->orderBy('id');
            },
            'injuries.workoutSessions.sessionExercises.exercise',
            'injuries.formEntries.template',
            'injuries.formEntries.answers.templateField',
            'injuries.lifestyles',
            'injuries.psychologicalRecords',
            'injuries.documents',
        ]);

        $formEntries = FormEntry::query()
            ->where('patient_user_id', $patient->user_id)
            ->with(['template', 'answers.templateField', 'injury', 'session'])
            ->orderByDesc('filled_at')
            ->orderByDesc('id')
            ->get();

        $pdf = Pdf::loadView('exports.patient-record', [
            'patient' => $patient,
            'sections' => $sections,
            'medications' => $patient->medicationHistory,
            'medicalHistory' => $patient->medicalHistory,
            'surgicalHistory' => $patient->surgicalHistory,
            'rehabilitation' => $patient->previousRehabilation,
            'cases' => $patient->injuries,
            'formEntries' => $formEntries,
            'logoDataUri' => ExportLogoHelper::logoDataUri(),
            'generatedBy' => $generatedBy,
        ])->setPaper('A4', 'portrait');

        return $pdf;
    }
}
