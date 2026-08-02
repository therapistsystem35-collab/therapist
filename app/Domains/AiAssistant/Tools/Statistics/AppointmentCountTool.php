<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Statistics;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;

final class AppointmentCountTool implements IAiTool
{
    private const ALLOWED_STATUSES = [
        'scheduled',
        'confirmed',
        'completed',
        'cancelled',
        'missed',
    ];

    public function __construct(
        private readonly IAppointmentRepository $appointmentRepository,
    ) {}

    public function name(): string
    {
        return 'appointmentCount';
    }

    public function description(): string
    {
        return 'Count your appointments in a date range, optionally filtered by status.';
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
                    'description' => 'Range start date (Y-m-d).',
                ],
                'end_date' => [
                    'type' => 'string',
                    'description' => 'Range end date (Y-m-d).',
                ],
                'status' => [
                    'type' => ['string', 'null'],
                    'enum' => ['scheduled', 'confirmed', 'completed', 'cancelled', 'missed', null],
                    'description' => 'Optional appointment status filter.',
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

        $status = $args['status'] ?? null;
        if ($status === '' || $status === null) {
            $status = null;
        } else {
            $status = (string) $status;
            if (! in_array($status, self::ALLOWED_STATUSES, true)) {
                $status = null;
            }
        }

        $count = $this->appointmentRepository->countForRange(
            $ctx->therapistId,
            $startDate,
            $endDate,
            $status,
        );

        return ToolPayloadRedactor::redact([
            'count' => $count,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => $status,
        ], ['count', 'start_date', 'end_date', 'status']);
    }
}
