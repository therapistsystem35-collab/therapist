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
 * The report mirrors the therapist case detail page: case info, pain map,
 * sessions, and assigned templates. The legacy $sections argument is accepted
 * for route compatibility but no longer controls extra patient-level content.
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
            'therapist',
        ]);

        $pdf = Pdf::loadView('exports.case-report', [
            'patient' => $patient,
            'case' => $case,
            'therapist' => $case->therapist,
            'sessions' => $case->workoutSessions,
            'sections' => $sections,
            'logoDataUri' => ExportLogoHelper::logoDataUri(),
        ])->setPaper('A4', 'portrait');

        return $pdf;
    }
}
