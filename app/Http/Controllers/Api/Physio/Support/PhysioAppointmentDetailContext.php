<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio\Support;

use App\Domains\Appointments\DTO\AppointmentDetailContextData;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Sessions\Services\SessionService;

/**
 * Last session, sessions of the appointment's day and the day's Session Fees payment state for the
 * appointment detail modal. Every read is scoped to the acting therapist. It lives in the HTTP support
 * layer, next to PhysioRecords, because it joins Sessions and Finance reads for an Appointments screen:
 * Appointments does not import another domain's Services (CrossDomainImportTest).
 */
final class PhysioAppointmentDetailContext
{
    public function __construct(
        private readonly SessionService $sessions,
        private readonly TransactionService $transactions,
    ) {}

    public function execute(int $therapistId, AppointmentSchedule $appointment): AppointmentDetailContextData
    {
        $appointment->loadMissing('patient:id,user_id');
        $patient = $appointment->patient;
        $userId = (int) ($patient?->user_id ?? 0);

        if ($patient === null || $userId <= 0) {
            return AppointmentDetailContextData::empty();
        }

        $date = $appointment->date->format('Y-m-d');
        $lastSession = $this->sessions->findLastSessionForTherapistPatient($therapistId, $userId);
        $daySessions = $this->sessions->findDaySessionsForPatient($therapistId, $userId, $date);

        $payments = $daySessions->isNotEmpty()
            ? $this->transactions->sumSessionPayments($therapistId, (int) $patient->id, $date)
            : ['total' => 0.0, 'count' => 0];

        return new AppointmentDetailContextData(
            lastSession: $lastSession,
            daySessions: $daySessions,
            dayPaid: $payments['count'] > 0,
            dayPaidTotal: (float) $payments['total'],
        );
    }
}
