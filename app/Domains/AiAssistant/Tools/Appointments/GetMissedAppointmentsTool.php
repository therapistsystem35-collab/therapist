<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Appointments;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ClampToolLimit;
use App\Domains\AiAssistant\Support\MapAppointmentRow;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;

final class GetMissedAppointmentsTool implements IAiTool
{
    public function __construct(
        private readonly IAppointmentRepository $appointmentRepository,
    ) {}

    public function name(): string
    {
        return 'getMissedAppointments';
    }

    public function description(): string
    {
        return 'List your missed (no-show) appointments in a date range.';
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
                'patient_id' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Optional patient id from a previous search.',
                ],
                'limit' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Max results (1–20). Defaults to 10.',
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

        $patientId = isset($args['patient_id']) ? (int) $args['patient_id'] : null;
        if ($patientId !== null && $patientId <= 0) {
            $patientId = null;
        }

        $limit = ClampToolLimit::clamp($args['limit'] ?? null);

        $appointments = $this->appointmentRepository
            ->getForRange(
                $ctx->therapistId,
                $startDate,
                $endDate,
                'missed',
                $patientId,
            )
            ->take($limit)
            ->map(fn (AppointmentSchedule $row): array => MapAppointmentRow::map($row))
            ->values()
            ->all();

        return ToolPayloadRedactor::redact([
            'appointments' => $appointments,
        ], ['appointments']);
    }
}
