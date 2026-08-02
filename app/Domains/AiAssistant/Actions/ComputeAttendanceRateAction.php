<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Actions;

use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;

final class ComputeAttendanceRateAction
{
    public function __construct(
        private readonly IAppointmentRepository $appointmentRepository,
    ) {}

    /**
     * @return array{
     *     rate: float|null,
     *     attended: int,
     *     total: int,
     *     start_date: string,
     *     end_date: string
     * }
     */
    public function execute(int $therapistId, string $startDate, string $endDate): array
    {
        $attended = $this->appointmentRepository->countForRange(
            $therapistId,
            $startDate,
            $endDate,
            'completed',
        );

        $missed = $this->appointmentRepository->countForRange(
            $therapistId,
            $startDate,
            $endDate,
            'missed',
        );

        $total = $attended + $missed;
        $rate = $total > 0
            ? round($attended / $total, 2)
            : null;

        return [
            'rate' => $rate,
            'attended' => $attended,
            'total' => $total,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }
}
