<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\Enums\PatientExportType;
use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Exports\Support\SharedExportLifecycle;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Storage\Support\R2PathBuilder;
use RuntimeException;

final class GeneratePatientExportAction
{
    public function __construct(
        private readonly RenderPatientCaseReportAction $caseReportAction,
        private readonly RenderPatientSessionReportAction $sessionReportAction,
        private readonly SharedExportLifecycle $exportLifecycle,
    ) {}

    public function execute(PatientExportRequest $request): void
    {
        $this->exportLifecycle->markGenerating($request);

        $payload = $request->payload ?? [];
        $patientUserId = (int) $request->patient_user_id;

        $result = match ($request->export_type) {
            PatientExportType::CaseReportPdf => $this->generateCaseReport($patientUserId, $payload),
            PatientExportType::SessionReportPdf => $this->generateSessionReport($patientUserId, $payload),
        };

        $timestamp = now()->format('Ymd_His');
        $r2Path = R2PathBuilder::patientExportPath(
            $patientUserId,
            $request->export_type->value,
            $timestamp,
            $request->export_type->extension(),
        );

        $this->exportLifecycle->completeWithContents($request, $r2Path, $result['contents'], [
            'file_name' => $result['file_name'],
            'mime_type' => $result['mime_type'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generateCaseReport(int $patientUserId, array $payload): array
    {
        $injuryId = (int) ($payload['injury_id'] ?? 0);
        $injury = Injury::query()->find($injuryId);

        if ($injury === null || (int) $injury->user_id !== $patientUserId) {
            throw new RuntimeException('Case report export target is invalid.');
        }

        $pdf = $this->caseReportAction->execute($injury);

        return [
            'contents' => $pdf->output(),
            'file_name' => 'case-report-'.$injuryId.'-'.now()->format('Y-m-d').'.pdf',
            'mime_type' => 'application/pdf',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{contents: string, file_name: string, mime_type: string}
     */
    private function generateSessionReport(int $patientUserId, array $payload): array
    {
        $sessionId = (int) ($payload['session_id'] ?? 0);
        $session = WorkoutSession::query()->with('injury')->find($sessionId);
        $injury = $session?->injury;

        if ($session === null || $injury === null || (int) $injury->user_id !== $patientUserId) {
            throw new RuntimeException('Session report export target is invalid.');
        }

        $pdf = $this->sessionReportAction->execute($session);

        return [
            'contents' => $pdf->output(),
            'file_name' => 'session-report-'.$sessionId.'-'.now()->format('Y-m-d').'.pdf',
            'mime_type' => 'application/pdf',
        ];
    }
}
