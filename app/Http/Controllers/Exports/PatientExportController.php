<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Core\Support\EncryptedId;
use App\Domains\Exports\Actions\RequestPatientExportAction;
use App\Domains\Exports\DTO\RequestPatientExportData;
use App\Domains\Exports\Enums\PatientExportType;
use App\Domains\Exports\Exceptions\PatientExportAlreadyInProgressException;
use App\Domains\PatientPortal\Services\PatientRecordAccessGuard;
use App\Http\Controllers\Api\Patient\Support\PatientRecords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

/**
 * Queues patient case/session PDFs onto the exports worker (P8-01).
 * Inline PDF viewing stays on PatientReportViewService (separate path); both check PatientRecordAccessGuard.
 */
final class PatientExportController extends Controller
{
    public function __construct(
        private readonly RequestPatientExportAction $requestExportAction,
        private readonly PatientRecordAccessGuard $access,
    ) {}

    public function caseReport(string $injuryId): RedirectResponse
    {
        $injuryId = EncryptedId::decode($injuryId);
        $userId = (int) PatientRecords::viewer()->id;
        $this->access->case($userId, $injuryId, closedOnly: true);

        return $this->queue(
            PatientExportType::CaseReportPdf,
            $userId,
            ['injury_id' => $injuryId],
        );
    }

    public function sessionReport(string $sessionId): RedirectResponse
    {
        $sessionId = EncryptedId::decode($sessionId);
        $userId = (int) PatientRecords::viewer()->id;
        $this->access->session($userId, $sessionId);

        return $this->queue(
            PatientExportType::SessionReportPdf,
            $userId,
            ['session_id' => $sessionId],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function queue(PatientExportType $type, int $userId, array $payload): RedirectResponse
    {
        try {
            $this->requestExportAction->execute(new RequestPatientExportData(
                exportType: $type,
                patientUserId: $userId,
                requestedBy: $userId,
                payload: $payload,
            ));
        } catch (PatientExportAlreadyInProgressException $exception) {
            session()->flash('status', __('patient.messages.export_in_progress', ['message' => $exception->getMessage()]));

            return back();
        }

        session()->flash('status', __('patient.messages.export_preparing_title').': '.__('patient.messages.export_preparing_body'));

        return back();
    }
}
