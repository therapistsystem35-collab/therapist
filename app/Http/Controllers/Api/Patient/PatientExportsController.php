<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Domains\Exports\Actions\RequestPatientExportAction;
use App\Domains\Exports\DTO\RequestPatientExportData;
use App\Domains\Exports\Enums\PatientExportType;
use App\Domains\Exports\Exceptions\PatientExportAlreadyInProgressException;
use App\Http\Controllers\Api\Patient\Support\PatientRecords;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;

/**
 * JSON form of PatientExportController. The Blade routes stay GET redirects.
 * Queued answers 202 with the toast copy (`title`, `message`); an export already running is a 409.
 */
final class PatientExportsController
{
    public function __construct(
        private readonly RequestPatientExportAction $requestExportAction,
        private readonly PatientRecords $records,
    ) {}

    public function caseReport(string $injury): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        [$record] = $this->records->case($viewer, $injury);
        abort_unless($record->status === 'closed', 403);

        return $this->queue(PatientExportType::CaseReportPdf, (int) $viewer->id, ['injury_id' => (int) $record->id]);
    }

    public function sessionReport(string $session): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        [$record] = $this->records->session($viewer, $session);

        return $this->queue(PatientExportType::SessionReportPdf, (int) $viewer->id, ['session_id' => (int) $record->id]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function queue(PatientExportType $type, int $userId, array $payload): JsonResponse
    {
        try {
            $this->requestExportAction->execute(new RequestPatientExportData(
                exportType: $type,
                patientUserId: $userId,
                requestedBy: $userId,
                payload: $payload,
            ));
        } catch (PatientExportAlreadyInProgressException $exception) {
            abort(409, $exception->getMessage());
        }

        return MutationResultResource::of([
            'queued' => true,
            'title' => 'Preparing your PDF',
            'message' => 'You will get a notification with a download link when it is ready.',
        ], 202);
    }
}
