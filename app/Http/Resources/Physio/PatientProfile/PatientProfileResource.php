<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\PatientProfile;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseBodyAreas;
use App\Domains\PatientPortal\DTO\PatientActivationFlagsData;
use App\Domains\Patients\Actions\Patient\SetPatientAppointmentRemindersAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Enums\Gender;
use App\Http\Resources\Shared\Patients\PatientHeaderResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The physio patient profile (F8): header, information card and the case table. Spreads the shared
 * {@see PatientHeaderResource}, then overrides `age` with the profile's rule (no age without a birth
 * date or under one year) and adds the profile-only keys.
 *
 * @mixin Patient
 */
final class PatientProfileResource extends JsonResource
{
    /**
     * @param  Collection<int, Injury>  $cases  InjuryService::listForPatientProfile()
     * @param  AppointmentSchedule|null  $nextAppointment  AppointmentRepository::nextNonCancelledForPatient()
     * @param  int  $healthProfileCount  PatientService::healthProfileRecordCount()
     */
    public function __construct(
        Patient $patient,
        private readonly Collection $cases,
        private readonly ?AppointmentSchedule $nextAppointment,
        private readonly int $healthProfileCount,
        private readonly bool $canRemove,
        private readonly PatientActivationFlagsData $activation,
    ) {
        parent::__construct($patient);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Patient $patient */
        $patient = $this->resource;
        $account = $patient->user;
        $id = EncryptedId::encode((int) $patient->id);
        $cases = $this->cases
            ->map(static fn (Injury $case): array => (new PatientProfileCaseResource($case, $id))->resolve($request))
            ->all();
        $birthDate = $account?->date_of_birth;
        $age = $birthDate?->age ?? 0;
        $ageYears = $birthDate === null || $age <= 0 ? null : $age;

        return [
            'patient_id' => $id,
            ...(new PatientHeaderResource($account, $this->cases, $this->nextAppointment))->resolve($request),
            'age' => $ageYears === null ? null : $ageYears.' yrs',
            'age_years' => $ageYears,
            'gender_key' => Gender::tryFromLoose($account?->gender)?->value,
            'date_of_birth' => $birthDate?->format('Y-m-d'),
            'health_profile_count' => $this->healthProfileCount,
            'file_no' => $patient->file_no,
            'is_clinic_patient' => (bool) $patient->is_clinic_patient,
            'is_private_patient' => (bool) $patient->is_private_patient,
            'reminders_enabled' => (bool) ($patient->appointment_reminders_enabled ?? true),
            'reminders_locked_by' => $this->remindersLockedBy($patient),
            'can_remove' => $this->canRemove,
            'activation' => [
                'can_send' => $this->activation->canSend,
                'can_resend' => $this->activation->canResend,
                'phone' => $this->activation->phone,
            ],
            'phone' => $account?->phone,
            'phone_display' => filled($account?->phone) ? app(PhoneDisplayFormatter::class)->format($account->phone) : null,
            'email' => filled($account?->email) ? (string) $account->email : null,
            'links' => [
                'appointments' => '/physio-dashboard/patients/appointments?patient_id='.$id,
                'patients' => '/physio-dashboard/patients',
            ],
            'cases' => $cases,
            'body_areas' => CaseBodyAreas::values(),
        ];
    }

    /** Who turned reminders off when only they may turn them back on. */
    private function remindersLockedBy(Patient $patient): ?string
    {
        if ((bool) ($patient->appointment_reminders_enabled ?? true)) {
            return null;
        }

        $by = (string) $patient->appointment_reminders_disabled_by;

        return in_array($by, [
            SetPatientAppointmentRemindersAction::SOURCE_PATIENT,
            SetPatientAppointmentRemindersAction::SOURCE_GUARDIAN,
        ], true) ? $by : null;
    }
}
