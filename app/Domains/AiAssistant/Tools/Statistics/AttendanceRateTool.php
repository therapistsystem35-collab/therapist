<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Statistics;

use App\Domains\AiAssistant\Actions\ComputeAttendanceRateAction;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;

final class AttendanceRateTool implements IAiTool
{
    public function __construct(
        private readonly ComputeAttendanceRateAction $computeAttendanceRateAction,
    ) {}

    public function name(): string
    {
        return 'attendanceRate';
    }

    public function description(): string
    {
        return 'Show attendance rate for a date range (attended visits vs completed plus missed).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['start_date', 'end_date'],
            'properties' => [
                'start_date' => [
                    'type' => 'string',
                    'description' => 'Inclusive start date (Y-m-d).',
                ],
                'end_date' => [
                    'type' => 'string',
                    'description' => 'Inclusive end date (Y-m-d).',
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

        $startDate = isset($args['start_date']) ? (string) $args['start_date'] : '';
        $endDate = isset($args['end_date']) ? (string) $args['end_date'] : '';

        if ($startDate === '' || $endDate === '') {
            return ['error' => 'not_found_or_forbidden'];
        }

        $result = $this->computeAttendanceRateAction->execute(
            $ctx->therapistId,
            $startDate,
            $endDate,
        );

        return ToolPayloadRedactor::redact($result, [
            'rate',
            'attended',
            'total',
            'start_date',
            'end_date',
        ]);
    }
}
