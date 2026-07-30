<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * Render a single case report as a downloadable PDF.
 *
 * The case-level assessments (physical, lifestyle, psychological) are
 * always included when present. The list of sections only controls the
 * patient-level extras (personal_info, referral, cases, notes).
 *
 * Authorization is the caller's responsibility. This action assumes the
 * therapist owns both the patient and the case.
 */
class ExportCaseReportAction
{
    /**
     * @param  array<int, string>  $sections
     */
    public function execute(Patient $patient, Injury $case, array $sections): DomPdf
    {
        $patient->loadMissing('user');

        $case->load([
            'workoutSessions',
            'formEntries.template',
            'formEntries.answers.templateField',
            'lifestyles',
            'psychologicalRecords',
        ]);

        $pdf = Pdf::loadView('exports.case-report', [
            'patient' => $patient,
            'case' => $case,
            'sessions' => $case->workoutSessions,
            'sections' => $sections,
            'logoDataUri' => ExportLogoHelper::logoDataUri(),
        ])->setPaper('A4', 'portrait');

        return $pdf;
    }
}
