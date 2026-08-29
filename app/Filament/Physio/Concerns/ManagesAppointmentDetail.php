<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Appointments\Actions\CancelAppointmentAction;
use App\Domains\Appointments\Actions\CompleteAppointmentAction;
use App\Domains\Appointments\Actions\DeleteAppointmentAction;
use App\Domains\Appointments\Actions\MarkNoShowAction;
use App\Domains\Appointments\Actions\RescheduleToScheduledAction;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Sessions\Models\WorkoutSession;
use Throwable;

/**
 * Shared appointment detail panel (open/close, status actions, delete).
 *
 * Host page must use NotifiesWithFilament. Override
 * {@see afterAppointmentDetailMutation()} for calendar cache busting.
 */
trait ManagesAppointmentDetail
{
    public bool $showDetail = false;

    public int $detailApptId = 0;

    public function openDetail(int $id): void
    {
        $this->detailApptId = $id;
        $this->showDetail = true;
    }

    public function closeDetail(): void
    {
        $this->showDetail = false;
        $this->detailApptId = 0;
    }

    public function getDetailAppointment(): ?AppointmentSchedule
    {
        if ($this->detailApptId === 0) {
            return null;
        }

        return app(IAppointmentRepository::class)->findForTherapist(
            $this->detailApptId,
            $this->appointmentDetailTherapistId(),
        )?->loadMissing([
            'patient.user:id,first_name,last_name,phone',
            'injury:id,user_id,title,status',
        ]);
    }

    /**
     * @return array{lastSession: ?WorkoutSession, visitNumber: int}
     */
    public function getDetailContext(): array
    {
        if ($this->detailApptId === 0) {
            return ['lastSession' => null, 'visitNumber' => 0];
        }

        $detail = $this->getDetailAppointment();
        if ($detail === null) {
            return ['lastSession' => null, 'visitNumber' => 0];
        }

        $patientUserId = (int) ($detail->patient?->user_id ?? 0);

        $lastSession = $patientUserId > 0
            ? $this->getLastSessionForPatient($patientUserId)
            : null;

        $visitNumber = AppointmentSchedule::query()
            ->where('therapist_id', $this->appointmentDetailTherapistId())
            ->where('patient_id', (int) $detail->patient_id)
            ->where('id', '<=', (int) $detail->id)
            ->whereNotIn('status', [
                AppointmentStatus::Cancelled->value,
            ])
            ->count();

        return [
            'lastSession' => $lastSession,
            'visitNumber' => $visitNumber,
        ];
    }

    /**
     * Clinical context for the already-open detail overlay. Loaded after the
     * overlay is visible so it never blocks the open.
     *
     * @return array{dateLabel: string, painBefore: ?int, painAfter: ?int}|null
     */
    public function loadDetailLastSession(int $id): ?array
    {
        $this->skipRender();

        $appointment = AppointmentSchedule::query()
            ->with('patient:id,user_id')
            ->whereKey($id)
            ->where('therapist_id', $this->appointmentDetailTherapistId())
            ->first();

        $patientUserId = (int) ($appointment?->patient?->user_id ?? 0);

        if ($patientUserId <= 0) {
            return null;
        }

        $session = $this->getLastSessionForPatient($patientUserId);

        if ($session === null) {
            return null;
        }

        return [
            'dateLabel' => $session->session_date->format('M j, Y'),
            'painBefore' => $session->pain_level_before !== null ? (int) $session->pain_level_before : null,
            'painAfter' => $session->pain_level_after !== null ? (int) $session->pain_level_after : null,
        ];
    }

    public function completeAppointment(int $id): void
    {
        try {
            app(CompleteAppointmentAction::class)->execute($id, $this->appointmentDetailTherapistId());

            $this->closeDetail();
            $this->afterAppointmentDetailMutation();

            $this->notifySuccess('Appointment completed.');
        } catch (Throwable $e) {
            $this->notifyError($e->getMessage());
        }
    }

    public function cancelAppointment(int $id): void
    {
        try {
            app(CancelAppointmentAction::class)->execute($id, $this->appointmentDetailTherapistId());

            $this->closeDetail();
            $this->afterAppointmentDetailMutation();

            $this->notifySuccess('Appointment cancelled.');
        } catch (Throwable $e) {
            $this->notifyError($e->getMessage());
        }
    }

    public function markNoShow(int $id): void
    {
        try {
            app(MarkNoShowAction::class)->execute($id, $this->appointmentDetailTherapistId());

            $this->closeDetail();
            $this->afterAppointmentDetailMutation();

            $this->notifySuccess('Appointment marked as no-show.');
        } catch (Throwable $e) {
            $this->notifyError($e->getMessage());
        }
    }

    public function rescheduleToActive(int $id): void
    {
        try {
            $appt = app(IAppointmentRepository::class)->findForTherapist(
                $id,
                $this->appointmentDetailTherapistId(),
            );

            if ($appt === null) {
                $this->notifyError('Appointment not found.');

                return;
            }

            app(RescheduleToScheduledAction::class)->execute($id, $this->appointmentDetailTherapistId());

            $this->closeDetail();
            $this->afterAppointmentDetailMutation();

            $this->notifySuccess('Appointment set to scheduled.');
        } catch (Throwable $e) {
            $this->notifyError($e->getMessage());
        }
    }

    public function deleteAppointment(int $id): void
    {
        try {
            app(DeleteAppointmentAction::class)->execute($id, $this->appointmentDetailTherapistId());

            $this->showDetail = false;
            $this->detailApptId = 0;
            $this->afterAppointmentDetailMutation();

            $this->notifySuccess('Appointment deleted.');
        } catch (Throwable $e) {
            $this->notifyError($e->getMessage());
        }
    }

    protected function appointmentDetailTherapistId(): int
    {
        return (int) auth()->id();
    }

    protected function afterAppointmentDetailMutation(): void
    {
        //
    }

    private function getLastSessionForPatient(int $patientUserId): ?WorkoutSession
    {
        return WorkoutSession::query()
            ->whereHas('injury', fn ($q) => $q->where('user_id', $patientUserId))
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->first();
    }
}
