<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Services\PatientReportViewService;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Inline case/session PDFs for the signed-in patient. Ownership, reports access and case
 * status are checked in PatientReportViewService; queued downloads are PatientExportController.
 */
final class PatientReportViewController extends Controller
{
    public function __construct(
        private readonly PatientReportViewService $reports,
    ) {}

    public function caseReport(string $injuryId): Response
    {
        return $this->inline($this->reports->getCaseReportForViewing(EncryptedId::decode($injuryId), (int) auth()->id()));
    }

    public function sessionReport(string $sessionId): Response
    {
        return $this->inline($this->reports->getSessionReportForViewing(EncryptedId::decode($sessionId), (int) auth()->id()));
    }

    /**
     * @param  array{pdf: string, filename: string}  $result
     */
    private function inline(array $result): Response
    {
        return response($result['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
        ]);
    }
}
