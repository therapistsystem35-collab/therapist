<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Patients\DTO\Patient\SetPatientAppointmentRemindersData;
use App\Domains\Patients\Events\PatientAppointmentRemindersChanged;
use App\Domains\Patients\Exceptions\PatientRemindersTurnedOffByPatientException;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Turns appointment reminders on or off for one therapist-patient relationship.
 *
 * Who is acting is decided here from the actor's real relationship to the
 * patient row, never from caller input: the owning therapist, the patient, or
 * an active guardian. When the patient or a guardian turned reminders off, the
 * therapist cannot turn them back on.
 */
class SetPatientAppointmentRemindersAction
{
    public const string SOURCE_THERAPIST = 'therapist';

    public const string SOURCE_PATIENT = 'patient';

    public const string SOURCE_GUARDIAN = 'guardian';

    public const string AUDIT_ACTION = 'patient.appointment_reminders_updated';

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(SetPatientAppointmentRemindersData $data): Patient
    {
        return DB::transaction(function () use ($data): Patient {
            $patient = Patient::query()->lockForUpdate()->findOrFail($data->patientId);
            $actor = User::query()->findOrFail($data->actorUserId);
            $source = $this->resolveSource($actor, $patient);

            if ($data->enabled
                && $source === self::SOURCE_THERAPIST
                && in_array($patient->appointment_reminders_disabled_by, [self::SOURCE_PATIENT, self::SOURCE_GUARDIAN], true)) {
                throw PatientRemindersTurnedOffByPatientException::forTherapist();
            }

            $wasEnabled = (bool) $patient->appointment_reminders_enabled;

            if ($wasEnabled === $data->enabled) {
                return $patient;
            }

            $patient->forceFill([
                'appointment_reminders_enabled' => $data->enabled,
                'appointment_reminders_disabled_by' => $data->enabled ? null : $source,
            ])->save();

            // The Appointments listener cancels or re-arms and reports the counts back on the event.
            $changed = new PatientAppointmentRemindersChanged((int) $patient->id, $data->enabled, $data->actorUserId);
            event($changed);

            $this->auditLogService->log(
                self::AUDIT_ACTION,
                $patient,
                $data->actorUserId,
                ['appointment_reminders_enabled' => $wasEnabled],
                [
                    'appointment_reminders_enabled' => $data->enabled,
                    'source' => $source,
                    'pending_reminders_cancelled' => $changed->remindersCancelled,
                    'reminders_rearmed' => $changed->remindersRearmed,
                ],
            );

            return $patient->refresh();
        });
    }

    private function resolveSource(User $actor, Patient $patient): string
    {
        if ($actor->isPhysioTherapist() && (int) $patient->therapist_id === (int) $actor->id) {
            return self::SOURCE_THERAPIST;
        }

        if ($actor->isPatient()) {
            if ((int) $patient->user_id === (int) $actor->id) {
                return self::SOURCE_PATIENT;
            }

            $isActiveGuardian = GuardianPatient::query()
                ->active()
                ->where('guardian_user_id', $actor->id)
                ->where('patient_id', $patient->id)
                ->exists();

            if ($isActiveGuardian) {
                return self::SOURCE_GUARDIAN;
            }
        }

        throw new AuthorizationException('You cannot change reminders for this patient.');
    }
}
