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

final class GetTodayAppointmentsTool implements IAiTool
{
    public function __construct(
        private readonly IAppointmentRepository $appointmentRepository,
    ) {}

    public function name(): string
    {
        return 'getTodayAppointments';
    }

    public function description(): string
    {
        return 'List your appointments for today (or an optional date).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'date' => [
                    'type' => ['string', 'null'],
                    'description' => 'Optional override date (Y-m-d). Defaults to today.',
                ],
                'limit' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Max appointments to return (default 8, max 20).',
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

        $date = isset($args['date']) && is_string($args['date']) && trim($args['date']) !== ''
            ? trim($args['date'])
            : Carbon::today()->toDateString();

        $limit = ClampToolLimit::clamp($args['limit'] ?? null, default: 8);

        $appointments = $this->appointmentRepository
            ->getForDate($ctx->therapistId, $date)
            ->take($limit)
            ->map(fn (AppointmentSchedule $row): array => MapAppointmentRow::map($row))
            ->values()
            ->all();

        return ToolPayloadRedactor::redact([
            'appointments' => $appointments,
            'date' => $date,
        ], ['appointments', 'date']);
    }
}
