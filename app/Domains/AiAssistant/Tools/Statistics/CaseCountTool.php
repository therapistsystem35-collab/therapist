<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Statistics;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;

final class CaseCountTool implements IAiTool
{
    public function __construct(
        private readonly IPhysioPatientListService $patientListService,
    ) {}

    public function name(): string
    {
        return 'caseCount';
    }

    public function description(): string
    {
        return 'Count open and closed cases in your practice.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'status' => [
                    'type' => ['string', 'null'],
                    'enum' => ['open', 'closed', 'all', null],
                    'description' => 'open = patients with an open case; closed = closed-case only; all = both counts.',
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

        if (! in_array($status, ['open', 'closed', 'all'], true)) {
            $status = 'all';
        }

        $open = $this->patientListService->countOpenCasesForTherapist($ctx->therapistId);
        $closed = $this->patientListService->countClosedCasesForTherapist($ctx->therapistId);

        if ($status === 'open') {
            return ToolPayloadRedactor::redact([
                'count' => $open,
                'status' => 'open',
            ], ['count', 'status']);
        }

        if ($status === 'closed') {
            return ToolPayloadRedactor::redact([
                'count' => $closed,
                'status' => 'closed',
            ], ['count', 'status']);
        }

        return ToolPayloadRedactor::redact([
            'open_count' => $open,
            'closed_count' => $closed,
            'status' => 'all',
        ], ['open_count', 'closed_count', 'status']);
    }
}
