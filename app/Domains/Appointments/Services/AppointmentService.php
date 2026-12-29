<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Events\AppointmentPatientChanged;
use App\Domains\Appointments\Events\AppointmentRescheduled;
use App\Domains\Appointments\Exceptions\InvalidAppointmentDataException;
use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Jobs\CloseAppointmentAtEndTimeJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Appointments\Support\AppointmentScheduleStatusResolver;
use App\Domains\Appointments\Support\CalendarRealtime;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AppointmentService
{
    public function __construct(
        private readonly AppointmentRepository $repository,
        private readonly AppointmentReminderService $reminderService,
        private readonly AuditLogService $auditLogService,
        private readonly PhysioPatientListRepository $patientRepository,
        private readonly AppointmentClock $clock,
    ) {}

    // ─── Create ───────────────────────────────────────────────────────────────
    // Ownership is verified twice: patient → therapist, then injury → patient.
    // Status starts as Scheduled in the repository, then resolves from the
    // appointment window: past end time → Completed, otherwise Scheduled.

    /**
     * @param  bool  $bySystem  True when the system creates the appointment on nobody's
     *                          behalf (online booking direct confirm, spec 11.2): the first
     *                          status event, the audit row and the reminder arming record
     *                          source `system` and no actor instead of the therapist.
     *                          Defaulted so every existing caller is unchanged.
     */
    public function create(CreateAppointmentData $data, bool $bySystem = false): AppointmentSchedule
    {
        $data = $this->coerceGuestNameToOwnedPatient($data);

        AppointmentFieldGuard::assertValidForCreate($data);

        $this->assertLocationBelongsToTherapist($data->therapistLocationId, $data->therapistId);

        if ($data->patientId !== null) {
            $patient = Patient::query()
                ->where('id', $data->patientId)
                ->where('therapist_id', $data->therapistId)
                ->first();

            abort_if($patient === null, 403);

            if ($data->injuryId !== null) {
                $injuryBelongsToPatient = Injury::query()
                    ->where('id', $data->injuryId)
                    ->where('user_id', $patient->user_id)
                    ->exists();

                abort_if(! $injuryBelongsToPatient, 403);
            }
        } else {
            abort_if($data->injuryId !== null, 403);
        }

        $actorId = $bySystem ? null : $data->therapistId;

        return DB::transaction(function () use ($data, $bySystem, $actorId): AppointmentSchedule {
            $appointment = $this->repository->create([
                'therapist_id' => $data->therapistId,
                'patient_id' => $data->patientId,
                'guest_patient_name' => $data->guestPatientName !== null
                    ? trim($data->guestPatientName)
                    : null,
                'injury_id' => $data->injuryId,
                'date' => $data->date,
                'time' => $data->time,
                'timezone' => $this->clock->practiceZone($data->therapistId),
                'duration' => $data->duration,
                'type' => $data->type->value,
                'location_type' => $data->locationType->value,
                'therapist_location_id' => $data->therapistLocationId,
                'notes' => $data->notes,
                'source' => $data->source->value,
            ]);

            $this->repository->recordInitialStatus(
                $appointment,
                $bySystem ? AppointmentStatusSource::System : AppointmentStatusSource::Therapist,
                $actorId,
            );

            $resolvedStatus = AppointmentScheduleStatusResolver::afterScheduleChange(
                AppointmentStatus::Scheduled,
                $this->clock->endAt($appointment),
                $this->clock->startAt($appointment),
            );

            if ($resolvedStatus !== $appointment->status) {
                $this->repository->updateStatus($appointment->id, $resolvedStatus, AppointmentStatusSource::System);
                $appointment = $appointment->fresh() ?? $appointment;
            }

            $this->auditLogService->log(
                AuditAction::AppointmentLocationTypeSet,
                $appointment,
                $actorId,
                [],
                ['location_type' => $appointment->location_type->value],
                actorType: $bySystem ? AuditActorType::System : null,
                withoutActor: $bySystem,
            );

            if ($appointment->status === AppointmentStatus::Scheduled) {
                $this->scheduleAutoClose($appointment);
            }

            $this->reminderService->arm($appointment, 'create', $actorId);

            CalendarRealtime::bump($data->therapistId);

            return $appointment->refresh();
        });
    }

    // ─── Update ───────────────────────────────────────────────────────────────
    // therapist_id, status, and workout_session_id are never in the update
    // payload — each has its own dedicated mutation path. Patient can be
    // reassigned when UpdateAppointmentData::$updatePatient is true.
    // Therapist can edit date/time/type/notes on ANY appointment regardless
    // of status, because clinical history corrections are part of normal
    // record-keeping.

    public function update(UpdateAppointmentData $data, int $therapistId, bool $byPatient = false): AppointmentSchedule
    {
        AppointmentFieldGuard::assertValidForUpdate($data);

        $this->assertLocationBelongsToTherapist($data->therapistLocationId, $therapistId);

        // One transaction, on the locked row: the edit, its audit rows, the status it resolves to, the
        // auto close and the reminder reset all land together, or none do (a failure half way must not
        // leave the new time with reminders still armed for the old one).
        return DB::transaction(fn (): AppointmentSchedule => $this->applyUpdate($data, $therapistId, $byPatient));
    }

    private function applyUpdate(UpdateAppointmentData $data, int $therapistId, bool $byPatient): AppointmentSchedule
    {
        $appointment = $this->repository->lockForTherapist($data->appointmentId, $therapistId);

        abort_if($appointment === null, 403);

        $originalStart = $this->scheduleStartKey($appointment);
        $originalDate = $appointment->date->format('Y-m-d');
        $originalTime = $this->auditTimeValue($appointment);
        $originalReminderSentAt = $appointment->reminder_sent_at;
        $originalLocationType = $appointment->location_type;
        $originalPatientId = $appointment->patient_id !== null ? (int) $appointment->patient_id : null;
        $originalLocationId = $appointment->therapist_location_id !== null ? (int) $appointment->therapist_location_id : null;
        $originalGuestName = filled($appointment->guest_patient_name)
            ? trim((string) $appointment->guest_patient_name)
            : null;

        $resolvedInjuryId = $this->resolveInjuryIdForUpdate($data, $appointment, $therapistId);

        $patientChanged = false;
        $payload = [
            'injury_id' => $resolvedInjuryId,
            'date' => $data->date,
            'time' => $data->time,
            'duration' => $data->duration,
            'type' => $data->type->value,
            'location_type' => $data->locationType->value,
            'therapist_location_id' => $data->therapistLocationId,
            'notes' => $data->notes,
        ];

        if ($data->updatePatient) {
            $this->assertPatientBelongsToTherapist($data->patientId, $therapistId);

            $nextPatientId = $data->patientId;
            $nextGuestName = $data->patientId !== null
                ? null
                : ($data->guestPatientName !== null ? trim($data->guestPatientName) : null);

            $patientChanged = $originalPatientId !== $nextPatientId
                || $originalGuestName !== $nextGuestName;

            $payload['patient_id'] = $nextPatientId;
            $payload['guest_patient_name'] = $nextGuestName;
        }

        if ($appointment->close_job_id !== null) {
            $this->repository->updateCloseJobId($appointment->id, null);
        }

        $updated = $this->repository->update($data->appointmentId, $payload);

        if ($originalLocationType !== $updated->location_type) {
            $this->auditLogService->log(
                AuditAction::AppointmentLocationTypeChanged,
                $updated,
                $therapistId,
                ['location_type' => $originalLocationType->value],
                ['location_type' => $updated->location_type->value],
            );
        }

        if ($patientChanged) {
            $this->auditLogService->log(
                AuditAction::AppointmentPatientChanged,
                $updated,
                $therapistId,
                [
                    'patient_id' => $originalPatientId,
                    'guest_patient_name' => $originalGuestName,
                ],
                [
                    'patient_id' => $updated->patient_id !== null ? (int) $updated->patient_id : null,
                    'guest_patient_name' => filled($updated->guest_patient_name)
                        ? trim((string) $updated->guest_patient_name)
                        : null,
                ],
            );
        }

        // A patient's own change is audited by its caller, under the patient and not the therapist.
        if (! $byPatient && ($originalDate !== $updated->date->format('Y-m-d')
            || $originalTime !== $this->auditTimeValue($updated))) {
            $this->auditLogService->log(
                AuditAction::AppointmentDatetimeChanged,
                $updated,
                $therapistId,
                [
                    'date' => $originalDate,
                    'time' => $originalTime,
                ],
                [
                    'date' => $updated->date->format('Y-m-d'),
                    'time' => $this->auditTimeValue($updated),
                ],
            );
        }

        // After date/time/duration change: derive status from the new window
        // (past → Completed, future → Scheduled) unless Cancelled/Missed —
        // those stay as therapist-conditioned statuses, except a Missed moved
        // to a start still ahead, which is Scheduled again (and loses its strike).
        $resolvedStatus = AppointmentScheduleStatusResolver::afterScheduleChange(
            $updated->status,
            $this->clock->endAt($updated),
            $this->clock->startAt($updated),
        );

        if ($resolvedStatus !== $updated->status) {
            $this->repository->updateStatus($updated->id, $resolvedStatus, AppointmentStatusSource::System);
            $updated = $updated->fresh() ?? $updated;
        }

        // Re-arm auto-close only while the row is Scheduled again.
        if ($updated->status === AppointmentStatus::Scheduled) {
            $this->scheduleAutoClose($updated);
        }

        if ($originalStart !== $this->scheduleStartKey($updated)) {
            $this->reminderService->resetAndReconcileAfterStartChange(
                $updated->id,
                $patientChanged,
                $originalDate,
                $originalTime,
                $updated->date->format('Y-m-d'),
                $this->auditTimeValue($updated),
                $originalReminderSentAt,
                $therapistId,
            );
        } elseif ($patientChanged) {
            if ($updated->patient_id === null && $updated->status === AppointmentStatus::Scheduled) {
                $this->reminderService->invalidate($updated->id);
            }
        }

        $movedPlace = $originalLocationId !== ($updated->therapist_location_id !== null ? (int) $updated->therapist_location_id : null);

        // A patient's own change has its own event: this one is the therapist moving it.
        if (! $byPatient && ($movedPlace || $originalStart !== $this->scheduleStartKey($updated)) && $updated->status === AppointmentStatus::Scheduled) {
            DB::afterCommit(function () use ($updated, $therapistId): void {
                try {
                    AppointmentRescheduled::dispatch((int) $updated->id, $therapistId);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        if ($patientChanged) {
            $this->announcePatientChanged((int) $updated->id, $therapistId, $originalPatientId, $updated->patient_id !== null ? (int) $updated->patient_id : null);
        }

        CalendarRealtime::bump($therapistId);

        return $updated->refresh();
    }

    /**
     * After commit, like AppointmentStatusChanged: a listener that cannot even be built must not turn a
     * saved edit into an error, so a failure is reported and the edit stands.
     */
    private function announcePatientChanged(int $appointmentId, int $therapistId, ?int $fromPatientId, ?int $toPatientId): void
    {
        DB::afterCommit(function () use ($appointmentId, $therapistId, $fromPatientId, $toPatientId): void {
            try {
                AppointmentPatientChanged::dispatch($appointmentId, $therapistId, $fromPatientId, $toPatientId);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    private function assertPatientBelongsToTherapist(?int $patientId, int $therapistId): void
    {
        if ($patientId === null) {
            return;
        }

        $owned = Patient::query()
            ->where('id', $patientId)
            ->where('therapist_id', $therapistId)
            ->exists();

        abort_if(! $owned, 403);
    }

    /**
     * Keep a linked case only when it still belongs to the appointment's
     * patient. Guest bookings and patient switches drop the case rather
     * than aborting the whole edit.
     */
    private function resolveInjuryIdForUpdate(
        UpdateAppointmentData $data,
        AppointmentSchedule $appointment,
        int $therapistId,
    ): ?int {
        $injuryId = $data->injuryId;
        $patientId = $data->updatePatient
            ? $data->patientId
            : ($appointment->patient_id !== null ? (int) $appointment->patient_id : null);

        if ($injuryId === null || $patientId === null) {
            return null;
        }

        $patientUserId = Patient::query()
            ->where('id', $patientId)
            ->where('therapist_id', $therapistId)
            ->value('user_id');

        if ($patientUserId === null) {
            return null;
        }

        $injuryBelongsToPatient = Injury::query()
            ->where('id', $injuryId)
            ->where('user_id', $patientUserId)
            ->exists();

        if (! $injuryBelongsToPatient) {
            abort_if(! $data->updatePatient, 403);

            return null;
        }

        return $injuryId;
    }

    // ─── Status transitions ───────────────────────────────────────────────────
    // canTransitionTo() is the single source of truth for legality.
    // Never hardcode status comparisons here.

    public function confirm(int $id, int $therapistId): void
    {
        $appointment = $this->guardOwnership($id, $therapistId);

        $this->guardTransition($appointment->status, AppointmentStatus::Scheduled);

        $this->repository->transitionStatus($id, AppointmentStatus::Scheduled, AppointmentStatusSource::Therapist, $therapistId);

        $this->reminderService->reconcileAfterRestore($id, $therapistId);
        CalendarRealtime::bump($therapistId);
    }

    public function complete(int $id, int $therapistId): void
    {
        $appointment = $this->guardOwnership($id, $therapistId);

        $this->guardStarted($appointment, 'completed');
        $this->guardTransition($appointment->status, AppointmentStatus::Completed);

        $this->repository->transitionStatus($id, AppointmentStatus::Completed, AppointmentStatusSource::Therapist, $therapistId);

        $this->reminderService->invalidate($id);
        CalendarRealtime::bump($therapistId);
    }

    public function cancel(int $id, int $therapistId): void
    {
        $appointment = $this->guardOwnership($id, $therapistId);

        $this->guardTransition($appointment->status, AppointmentStatus::Cancelled);

        $this->repository->transitionStatus($id, AppointmentStatus::Cancelled, AppointmentStatusSource::Therapist, $therapistId, clearCloseJob: true);

        // A cancel racing an in-flight reminder send must not wipe that send's claim (spec 13.8, edge 38).
        $this->reminderService->invalidateKeepingClaim($id);
        CalendarRealtime::bump($therapistId);
    }

    /**
     * The patient cancelled through their manage link (spec 13.5.2): the same steps as cancel() with the
     * status event recording the patient as the actor. No user id, the patient has no session.
     * Audit, the cutoff and the therapist notice belong to the booking Action that calls this.
     */
    public function cancelByPatient(int $id, int $therapistId): void
    {
        $appointment = $this->guardOwnership($id, $therapistId);

        $this->guardTransition($appointment->status, AppointmentStatus::Cancelled);

        $this->repository->transitionStatus($id, AppointmentStatus::Cancelled, AppointmentStatusSource::Patient, null, clearCloseJob: true);

        $this->reminderService->invalidateKeepingClaim($id);
        CalendarRealtime::bump($therapistId);
    }

    public function markNoShow(int $id, int $therapistId): void
    {
        $appointment = $this->guardOwnership($id, $therapistId);

        // Checked before the close job is cleared, so a refused call leaves the row untouched.
        $this->guardStarted($appointment, 'missed');

        $this->guardTransition($appointment->status, AppointmentStatus::Missed);

        $this->repository->transitionStatus($id, AppointmentStatus::Missed, AppointmentStatusSource::Therapist, $therapistId, clearCloseJob: true);

        $this->reminderService->invalidate($id);
        CalendarRealtime::bump($therapistId);
    }

    // ─── Revert any status back to Scheduled ─────────────────────────────────
    // Used by the detail modal's "Mark scheduled" action when the therapist
    // wants to undo a Completed / Cancelled / Missed appointment so the row
    // is once again the source of truth for an upcoming session. We rearm
    // the auto-close job because the appointment is once again active and
    // its end time is the trigger we want to react to.

    public function revertToScheduled(int $id, int $therapistId): void
    {
        $appointment = $this->guardOwnership($id, $therapistId);

        // A window that already closed can never be scheduled again — the
        // auto-close scheduler would immediately complete it back.
        if ($this->clock->endAt($appointment)->lte($this->clock->storageNow())) {
            throw new InvalidStatusTransitionException(
                'Cannot set an appointment back to scheduled after its end time has passed.'
            );
        }

        $this->guardTransition($appointment->status, AppointmentStatus::Scheduled);

        $this->repository->transitionStatus($id, AppointmentStatus::Scheduled, AppointmentStatusSource::Therapist, $therapistId);

        // transitionStatus() returns void, so re-fetch to pick up the new status
        // before handing the row to the auto-close scheduler.
        $refreshed = $this->repository->findForTherapist($id, $therapistId);
        if ($refreshed !== null) {
            $this->scheduleAutoClose($refreshed);
            $this->reminderService->reconcileAfterRestore($id, $therapistId);
        }

        CalendarRealtime::bump($therapistId);
    }

    // ─── Delete ───────────────────────────────────────────────────────────────
    // Therapist has full delete authority on any appointment they own — clinical
    // history correction is part of normal record-keeping (e.g. a row created
    // for the wrong patient must be removable even after it was completed).
    // The only enforced rule is therapist ownership.

    public function delete(int $id, int $therapistId): void
    {
        $this->guardOwnership($id, $therapistId);

        $this->reminderService->invalidate($id);
        $this->repository->delete($id, AppointmentStatusSource::Therapist, $therapistId);
        CalendarRealtime::bump($therapistId);
    }

    // ─── Link a workout session to a completed appointment ───────────────────
    // workout_session_id is stripped by the repository's update() — this is
    // the one mutation path that touches the model attribute directly.

    public function linkSession(int $appointmentId, int $sessionId, int $therapistId): void
    {
        $appointment = $this->guardOwnership($appointmentId, $therapistId);

        if ($appointment->status !== AppointmentStatus::Completed) {
            throw new InvalidStatusTransitionException(
                'Only completed appointments can be linked to a workout session.'
            );
        }

        $session = WorkoutSession::query()->find($sessionId);
        abort_if($session === null, 403);

        $sessionPatientUserId = Injury::query()
            ->where('id', $session->injury_id)
            ->value('user_id');

        $appointmentPatientUserId = Patient::query()
            ->where('id', $appointment->patient_id)
            ->value('user_id');

        abort_if(
            $sessionPatientUserId === null
            || $appointmentPatientUserId === null
            || (int) $sessionPatientUserId !== (int) $appointmentPatientUserId,
            403,
        );

        $appointment->workout_session_id = $session->id;
        $appointment->save();
    }

    // ─── Internal guards ─────────────────────────────────────────────────────

    /**
     * A therapist_location_id is client-editable, so the
     * UI-level scoping (dropdown listing only the therapist's own locations)
     * is not sufficient on its own — re-verify ownership here before persist.
     */
    private function assertLocationBelongsToTherapist(?int $therapistLocationId, int $therapistId): void
    {
        if ($therapistLocationId === null) {
            return;
        }

        $belongsToTherapist = TherapistLocation::query()
            ->whereKey($therapistLocationId)
            ->whereHas('therapistProfile', fn ($q) => $q->where('user_id', $therapistId))
            ->exists();

        abort_if(! $belongsToTherapist, 403);
    }

    private function guardOwnership(int $id, int $therapistId): AppointmentSchedule
    {
        $appointment = $this->repository->findForTherapist($id, $therapistId);

        abort_if($appointment === null, 403);

        return $appointment;
    }

    /**
     * Completed and Missed describe something that happened, so they need the appointment to have started.
     * Cancelled has no such rule: a session can be called off before or after its time.
     */
    private function guardStarted(AppointmentSchedule $appointment, string $status): void
    {
        if ($this->clock->startAt($appointment)->gt($this->clock->storageNow())) {
            throw new InvalidStatusTransitionException(
                "Cannot mark an appointment as {$status} before its start time."
            );
        }
    }

    private function guardTransition(AppointmentStatus $current, AppointmentStatus $next): void
    {
        if (! $current->canTransitionTo($next)) {
            throw new InvalidStatusTransitionException(sprintf(
                'Cannot transition appointment from %s to %s.',
                $current->value,
                $next->value,
            ));
        }
    }

    private function coerceGuestNameToOwnedPatient(CreateAppointmentData $data): CreateAppointmentData
    {
        if ($data->patientId !== null || $data->guestPatientName === null) {
            return $data;
        }

        $guestTrimmed = trim($data->guestPatientName);

        if ($guestTrimmed === '') {
            return $data;
        }

        $resolution = AppointmentFieldGuard::resolveOwnedPatientForTypedGuestName(
            $data->therapistId,
            $guestTrimmed,
            $this->patientRepository,
        );

        if ($resolution->isAmbiguous) {
            throw new InvalidAppointmentDataException(
                AppointmentFieldGuard::ambiguousOwnedPatientNameMessage($guestTrimmed),
            );
        }

        if ($resolution->patientId === null) {
            return $data;
        }

        return new CreateAppointmentData(
            therapistId: $data->therapistId,
            patientId: $resolution->patientId,
            guestPatientName: null,
            date: $data->date,
            time: $data->time,
            duration: $data->duration,
            type: $data->type,
            injuryId: $data->injuryId,
            notes: $data->notes,
            locationType: $data->locationType,
            therapistLocationId: $data->therapistLocationId,
            source: $data->source,
        );
    }

    private function scheduleStartKey(AppointmentSchedule $appointment): string
    {
        return $appointment->date->format('Y-m-d').' '.$this->auditTimeValue($appointment);
    }

    private function auditTimeValue(AppointmentSchedule $appointment): string
    {
        return substr((string) $appointment->time, 0, 8);
    }

    /**
     * Point the auto-close job at the row's current end instant, e.g. after a
     * practice zone change moved it. The superseded job exits at its
     * close_job_id check. Only Scheduled rows carry a close job.
     */
    public function rearmAutoClose(AppointmentSchedule $appointment): void
    {
        if ($appointment->status !== AppointmentStatus::Scheduled) {
            return;
        }

        $this->scheduleAutoClose($appointment);
    }

    /**
     * Mint a fresh correlation token, dispatch the auto-close job with a
     * delay until the appointment's end instant (practice zone), and persist
     * the token onto the appointment row. A backdated appointment (end
     * already in the past) dispatches with no delay so the queue worker
     * closes it as soon as it can.
     */
    private function scheduleAutoClose(AppointmentSchedule $appointment): void
    {
        $jobId = (string) Str::uuid();
        $endAt = $this->clock->endAt($appointment);
        $now = $this->clock->storageNow();
        $delay = $endAt->lte($now) ? $now : $endAt;

        CloseAppointmentAtEndTimeJob::dispatch($appointment->id, $jobId)
            ->delay(Carbon::instance($delay));

        $this->repository->updateCloseJobId($appointment->id, $jobId);
    }
}
