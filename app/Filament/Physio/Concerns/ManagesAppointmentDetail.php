<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Appointments\Actions\CancelAppointmentAction;
use App\Domains\Appointments\Actions\CompleteAppointmentAction;
use App\Domains\Appointments\Actions\DeleteAppointmentAction;
use App\Domains\Appointments\Actions\MarkNoShowAction;
use App\Domains\Appointments\Actions\RescheduleToScheduledAction;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Patients\Models\Patient;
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

        $visitNumber = app(IAppointmentRepository::class)->visitNumberFor(
            $this->appointmentDetailTherapistId(),
            (int) $detail->id,
            $detail->patient_id !== null ? (int) $detail->patient_id : null,
        );

        return [
            'lastSession' => $lastSession,
            'visitNumber' => $visitNumber,
        ];
    }

    /**
     * Clinical context for the already-open detail overlay. Loaded after the
     * overlay is visible so it never blocks the open.
     *
     * @return array{
     *     lastSession: ?array{dateLabel: string, painBefore: ?int, painAfter: ?int},
     *     daySessions: list<array{id: int, name: string, isPaid: bool, paidLabel: string, amountLabel: ?string}>
     * }
     */
    public function loadDetailContext(int $id): array
    {
        $this->skipRender();

        $empty = ['lastSession' => null, 'daySessions' => []];

        $appointment = app(IAppointmentRepository::class)->findForTherapist(
            $id,
            $this->appointmentDetailTherapistId(),
        )?->loadMissing('patient.user:id,first_name,middle_name,last_name');

        $patient = $appointment?->patient;
        $patientUserId = (int) ($patient?->user_id ?? 0);

        // Walk-in appointments have no patient record, so no sessions either.
        if ($appointment === null || $patient === null || $patientUserId <= 0) {
            return $empty;
        }

        return [
            'lastSession' => $this->presentLastSession(
                $this->getLastSessionForPatient($patientUserId),
            ),
            'daySessions' => $this->presentDaySessions(
                $patient,
                $appointment->date->format('Y-m-d'),
            ),
        ];
    }

    public function completeAppointment(int $id): void
    {
        $appt = $this->findOwnedAppointmentOrNotify($id);

        if ($appt === null) {
            return;
        }

        $this->authorize('update', $appt);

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
        $appt = $this->findOwnedAppointmentOrNotify($id);

        if ($appt === null) {
            return;
        }

        $this->authorize('update', $appt);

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
        $appt = $this->findOwnedAppointmentOrNotify($id);

        if ($appt === null) {
            return;
        }

        $this->authorize('update', $appt);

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
        $appt = $this->findOwnedAppointmentOrNotify($id);

        if ($appt === null) {
            return;
        }

        $this->authorize('update', $appt);

        try {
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
        $appt = $this->findOwnedAppointmentOrNotify($id);

        if ($appt === null) {
            return;
        }

        $this->authorize('delete', $appt);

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

    protected function findOwnedAppointmentOrNotify(int $id): ?AppointmentSchedule
    {
        $appt = app(IAppointmentRepository::class)->findForTherapist(
            $id,
            $this->appointmentDetailTherapistId(),
        );

        if ($appt === null) {
            $this->notifyError('Appointment not found.');

            return null;
        }

        return $appt;
    }

    protected function appointmentDetailTherapistId(): int
    {
        return (int) auth()->id();
    }

    protected function afterAppointmentDetailMutation(): void
    {
        //
    }

    /**
     * @return array{dateLabel: string, painBefore: ?int, painAfter: ?int}|null
     */
    private function presentLastSession(?WorkoutSession $session): ?array
    {
        if ($session === null) {
            return null;
        }

        return [
            'dateLabel' => $session->session_date->format('M j, Y'),
            'painBefore' => $session->pain_level_before !== null ? (int) $session->pain_level_before : null,
            'painAfter' => $session->pain_level_after !== null ? (int) $session->pain_level_after : null,
        ];
    }

    /**
     * Sessions this therapist logged for the patient on the appointment's own
     * date, with their payment state.
     *
     * Session fees carry no foreign key to `workout_sessions`: they are income
     * transactions matched on patient name + session date, so the paid state
     * resolved here is the whole day's and is shared by every row it returns.
     *
     * @return list<array{id: int, name: string, isPaid: bool, paidLabel: string, amountLabel: ?string}>
     */
    private function presentDaySessions(Patient $patient, string $date): array
    {
        $therapistId = $this->appointmentDetailTherapistId();

        $sessions = WorkoutSession::query()
            ->where('therapist_id', $therapistId)
            ->whereDate('session_date', $date)
            ->whereHas('injury', fn ($q) => $q->where('user_id', (int) $patient->user_id))
            ->with('injury:id,title')
            ->orderBy('id')
            ->get(['id', 'injury_id', 'session_date']);

        if ($sessions->isEmpty()) {
            return [];
        }

        $payment = app(ITransactionService::class)->sumSessionPayments(
            $therapistId,
            $patient->fullName(),
            $date,
        );

        $isPaid = (int) ($payment['count'] ?? 0) > 0;
        $amountLabel = $isPaid
            ? 'Session fees recorded for this day: '.$this->formatDetailAmount((float) ($payment['total'] ?? 0))
            : null;

        $total = $sessions->count();

        return $sessions
            ->values()
            ->map(fn (WorkoutSession $session, int $index): array => [
                'id' => (int) $session->id,
                'name' => $this->sessionDisplayName($session, $index, $total),
                'isPaid' => $isPaid,
                'paidLabel' => $isPaid ? 'Paid' : 'Not paid',
                'amountLabel' => $amountLabel,
            ])
            ->all();
    }

    /**
     * Sessions have no name column; the case title is the closest identity,
     * numbered when the patient had several on the same day.
     */
    private function sessionDisplayName(WorkoutSession $session, int $index, int $total): string
    {
        $title = trim((string) ($session->injury?->title ?? ''));
        $name = $title !== '' ? $title : 'Session';

        return $total > 1 ? sprintf('#%d · %s', $index + 1, $name) : $name;
    }

    private function formatDetailAmount(float $storageAmount): string
    {
        $profile = auth()->user()?->therapistProfile;

        return CurrencyHelper::formatStorageAmount(
            $storageAmount,
            $profile?->currency ?? 'USD',
            (float) ($profile?->lbp_rate ?? 90000.0),
        );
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
