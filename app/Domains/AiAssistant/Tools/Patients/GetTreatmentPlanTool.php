<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Patients;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use Carbon\CarbonInterface;

final class GetTreatmentPlanTool implements IAiTool
{
    public function __construct(
        private readonly ResolveOwnedPatient $resolveOwnedPatient,
        private readonly IInjuryService $injuryService,
    ) {}

    public function name(): string
    {
        return 'getTreatmentPlan';
    }

    public function description(): string
    {
        return 'Show treatment plan notes and key case details for a patient case.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'patient_id' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Patient id from a previous search or patient summary.',
                ],
                'file_no' => [
                    'type' => ['string', 'null'],
                    'description' => 'Patient file number.',
                ],
                'case_id' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Optional case id. If omitted, use the most recent active case.',
                ],
            ],
        ];
    }

    public function execute(array $args, ToolExecutionContext $ctx): array
    {
        try {
            ToolAuth::assertActivePhysio($ctx->therapistId);
        } catch (ToolAuthorizationException) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $patientId = isset($args['patient_id']) ? (int) $args['patient_id'] : null;
        if ($patientId !== null && $patientId <= 0) {
            $patientId = null;
        }

        $fileNo = isset($args['file_no']) ? (string) $args['file_no'] : null;
        $caseId = isset($args['case_id']) ? (int) $args['case_id'] : null;
        if ($caseId !== null && $caseId <= 0) {
            $caseId = null;
        }

        $patient = $this->resolveOwnedPatient->find(
            $ctx->therapistId,
            $patientId,
            $fileNo,
        );

        if ($patient === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $cases = $this->injuryService->listForPatient((int) $patient->user_id, $ctx->therapistId);

        if ($caseId !== null) {
            $case = $cases->first(fn (Injury $row): bool => (int) $row->id === $caseId);
        } else {
            $case = $cases
                ->filter(fn (Injury $row): bool => (string) $row->status === 'active')
                ->sortByDesc(function (Injury $row): string {
                    $date = $row->injury_date instanceof CarbonInterface
                        ? $row->injury_date->format('Y-m-d')
                        : (string) ($row->injury_date ?? '');

                    return sprintf('%s-%010d', $date, (int) $row->id);
                })
                ->first();
        }

        if ($case === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        return ToolPayloadRedactor::redact([
            'case_id' => (int) $case->id,
            'title' => $case->title,
            'notes' => $case->notes,
            'cause' => $case->cause,
            'body_area' => $case->body_area,
            'severity' => $case->severity,
            'status' => $case->status,
        ], ['case_id', 'title', 'notes', 'cause', 'body_area', 'severity', 'status']);
    }
}
