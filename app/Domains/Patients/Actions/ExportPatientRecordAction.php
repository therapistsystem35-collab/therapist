<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Domains\Patients\Models\Patient;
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
    public function execute(Patient $patient, array $sections): DomPdf
    {
        $patient->load([
            'user',
            'medicationHistory' => static function ($query): void {
                $query->orderByDesc('start_date')->orderByDesc('id');
            },
            'medicalHistory',
            'surgicalHistory',
            'previousRehabilation',
            'injuries' => static function ($query): void {
                $query->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
                    ->orderByDesc('id');
            },
            'injuries.workoutSessions',
        ]);

        $pdf = Pdf::loadView('exports.patient-record', [
            'patient' => $patient,
            'sections' => $sections,
            'medications' => $patient->medicationHistory,
            'medicalHistory' => $patient->medicalHistory,
            'surgicalHistory' => $patient->surgicalHistory,
            'rehabilitation' => $patient->previousRehabilation,
            'cases' => $patient->injuries,
        ])->setPaper('A4', 'portrait');

        return $pdf;
    }
}
