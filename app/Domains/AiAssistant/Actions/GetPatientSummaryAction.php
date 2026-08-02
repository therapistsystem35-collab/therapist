<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Actions;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Interface\Services\ISessionService;
use Carbon\Carbon;
use Carbon\CarbonInterface;

final class GetPatientSummaryAction
{
    public function __construct(
        private readonly IInjuryService $injuryService,
        private readonly IAppointmentRepository $appointmentRepository,
        private readonly ISessionService $sessionService,
    ) {}

    /**
     * @return array{
     *     case_count: int,
     *     active_case_titles: list<string>,
     *     next_appointment: array{date: string, time: string, status: string}|null,
     *     last_session_date: string|null
     * }
     */
    public function execute(Patient $patient, int $therapistId): array
    {
        $cases = $this->injuryService->listForPatient((int) $patient->user_id, $therapistId);

        $activeCaseTitles = $cases
            ->filter(fn (Injury $case): bool => (string) $case->status === 'active')
            ->map(fn (Injury $case): string => (string) $case->title)
            ->values()
            ->all();

        $today = Carbon::today()->toDateString();
        $end = Carbon::today()->addDays(90)->toDateString();

        $upcoming = $this->appointmentRepository->getForRange(
            $therapistId,
            $today,
            $end,
            patientId: (int) $patient->id,
        );

        $nextAppointment = null;
        /** @var AppointmentSchedule $appointment */
        foreach ($upcoming as $appointment) {
            $status = $appointment->status instanceof AppointmentStatus
                ? $appointment->status->value
                : (string) $appointment->status;

            if (in_array($status, ['cancelled', 'missed', 'completed'], true)) {
                continue;
            }

            $date = $appointment->date instanceof CarbonInterface
                ? $appointment->date->format('Y-m-d')
                : (string) $appointment->date;

            $time = (string) $appointment->time;
            if (preg_match('/^\d{2}:\d{2}/', $time) === 1) {
                $time = substr($time, 0, 5);
            }

            $nextAppointment = [
                'date' => $date,
                'time' => $time,
                'status' => $status,
            ];
            break;
        }

        $lastSessionDate = null;
        foreach ($cases as $case) {
            $latest = $this->sessionService->listForCase((int) $case->id)->first();
            if ($latest === null) {
                continue;
            }

            $sessionDate = $latest->session_date instanceof CarbonInterface
                ? $latest->session_date->format('Y-m-d')
                : (string) $latest->session_date;

            if ($lastSessionDate === null || $sessionDate > $lastSessionDate) {
                $lastSessionDate = $sessionDate;
            }
        }

        return [
            'case_count' => $cases->count(),
            'active_case_titles' => $activeCaseTitles,
            'next_appointment' => $nextAppointment,
            'last_session_date' => $lastSessionDate,
        ];
    }
}
