<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Statistics;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;

final class PatientCountTool implements IAiTool
{
    public function __construct(
        private readonly IPhysioPatientListService $patientListService,
    ) {}

    public function name(): string
    {
        return 'patientCount';
    }

    public function description(): string
    {
        return 'Count patients in your caseload (all, active with open cases, or inactive with closed cases only).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'status' => [
                    'type' => ['string', 'null'],
                    'enum' => ['all', 'active', 'inactive', null],
                    'description' => 'active = patients with an open case; inactive = closed-case only; all = full caseload.',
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

        $status = $args['status'] ?? 'all';

        if ($status === null || $status === '') {
            $status = 'all';
        }

        if (! in_array($status, ['all', 'active', 'inactive'], true)) {
            $status = 'all';
        }

        $count = match ($status) {
            'active' => $this->patientListService->countOpenCasesForTherapist($ctx->therapistId),
            'inactive' => $this->patientListService->countClosedCasesForTherapist($ctx->therapistId),
            default => $this->patientListService->countCaseloadForTherapist($ctx->therapistId),
        };

        return ToolPayloadRedactor::redact([
            'count' => $count,
            'status' => $status,
        ], ['count', 'status']);
    }
}
