<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Patients;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ClampToolLimit;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;

final class ListPatientCasesTool implements IAiTool
{
    public function __construct(
        private readonly ResolveOwnedPatient $resolveOwnedPatient,
        private readonly IInjuryService $injuryService,
    ) {}

    public function name(): string
    {
        return 'listPatientCases';
    }

    public function description(): string
    {
        return 'List cases (injuries) for one of your patients, with title, status, body area, and dates.';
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
                'limit' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Max cases (1–20). Defaults to 10.',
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
        $limit = ClampToolLimit::clamp($args['limit'] ?? null);

        $patient = $this->resolveOwnedPatient->find(
            $ctx->therapistId,
            $patientId,
            $fileNo,
        );

        if ($patient === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $cases = $this->injuryService
            ->listForPatient((int) $patient->user_id, $ctx->therapistId)
            ->take($limit)
            ->map(static function (Injury $injury): array {
                return [
                    'case_id' => (int) $injury->id,
                    'title' => (string) $injury->title,
                    'status' => (string) $injury->status,
                    'body_area' => $injury->body_area,
                    'severity' => $injury->severity,
                    'injury_date' => $injury->injury_date?->toDateString(),
                    'end_date' => $injury->end_date?->toDateString(),
                ];
            })
            ->values()
            ->all();

        return ToolPayloadRedactor::redact([
            'patient_id' => (int) $patient->id,
            'cases' => $cases,
        ], ['patient_id', 'cases']);
    }
}
