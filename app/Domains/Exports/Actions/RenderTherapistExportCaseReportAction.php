<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Domains\Injuries\Models\Injury;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * Renders a single case report PDF (case details + all of that case's
 * sessions and per-session exercises) for the bulk therapist export job.
 *
 * Runs inside a queued job with no request/session context, so $generatedBy
 * must always be supplied by the caller — this view never calls auth().
 * Assumes $case is already eager-loaded with workoutSessions.sessionExercises.exercise,
 * formEntries.template, formEntries.answers.templateField, lifestyles, psychologicalRecords.
 */
final class RenderTherapistExportCaseReportAction
{
    public function execute(Injury $case, string $generatedBy): DomPdf
    {
        return Pdf::loadView('exports.therapist-export-case-report', [
            'patient' => $case->patient,
            'case' => $case,
            'generatedBy' => $generatedBy,
            'logoDataUri' => ExportLogoHelper::logoDataUri(),
        ])->setPaper('A4', 'portrait');
    }
}
