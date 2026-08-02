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
use Carbon\Carbon;

final class GetUpcomingAppointmentsTool implements IAiTool
{
    public function __construct(
        private readonly IAppointmentRepository $appointmentRepository,
    ) {}

    public function name(): string
    {
        return 'getUpcomingAppointments';
    }

    public function description(): string
    {
        return 'List your upcoming scheduled appointments for the next N days (default 7).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'days' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Lookahead window in days (1–30). Defaults to 7.',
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

        $days = isset($args['days']) ? (int) $args['days'] : 7;
        $days = max(1, min(30, $days));
        $limit = ClampToolLimit::clamp($args['limit'] ?? null);

        $start = Carbon::today()->toDateString();
        $end = Carbon::today()->addDays($days)->toDateString();

        $appointments = $this->appointmentRepository
            ->getForRange(
                $ctx->therapistId,
                $start,
                $end,
                'scheduled',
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
