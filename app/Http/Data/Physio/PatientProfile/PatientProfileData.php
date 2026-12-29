<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientProfile;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseBodyAreas;
use App\Domains\PatientPortal\DTO\PatientActivationFlagsData;
use App\Domains\Patients\Actions\Patient\SetPatientAppointmentRemindersAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Enums\Gender;
use App\Http\Data\Shared\Patients\NextAppointmentData;
use App\Http\Data\Shared\Patients\PatientHeader;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/patients/{patient}: the patient profile page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientProfileData extends Data
{
    /**
     * @param  list<ProfileCaseData>  $cases
     * @param  list<string>  $bodyAreas
     */
    public function __construct(
        public string $patientId,
        public string $name,
        public string $initials,
        /** "36 yrs"; null without a birth date or under one year. */
        public ?string $age,
        public ?string $gender,
        public int $activeCases,
        public int $totalCases,
        /** The first visit dated today or later that is not cancelled, whatever its time or status. */
        public ?NextAppointmentData $nextAppointment,
        /** Whole years for the localised "N yrs"; same null rule as `age`. */
        public ?int $ageYears,
        /** Locale-neutral gender for the localised label: 'male' or 'female' (Gender). */
        public ?string $genderKey,
        /** Y-m-d */
        public ?string $dateOfBirth,
        /** Medical, surgical and rehab history rows plus the patient's documents. */
        public int $healthProfileCount,
        public ?string $fileNo,
        public bool $isClinicPatient,
        public bool $isPrivatePatient,
        public bool $remindersEnabled,
        /** Who turned reminders off when only they may turn them back on. */
        public ?string $remindersLockedBy,
        public bool $canRemove,
        public ProfileActivationData $activation,
        /** Raw, for `tel:` links. */
        public ?string $phone,
        /** The phone spaced for reading (PhoneDisplayFormatter). */
        public ?string $phoneDisplay,
        public ?string $email,
        public ProfileLinksData $links,
        public array $cases,
        public array $bodyAreas,
    ) {}

    /**
     * @param  Collection<int, Injury>  $cases  InjuryService::listForPatientProfile()
     * @param  AppointmentSchedule|null  $nextAppointment  AppointmentRepository::nextNonCancelledForPatient()
     * @param  int  $healthProfileCount  PatientService::healthProfileRecordCount()
     */
    public static function forPatient(
        Patient $patient,
        Collection $cases,
        ?AppointmentSchedule $nextAppointment,
        int $healthProfileCount,
        bool $canRemove,
        PatientActivationFlagsData $activation,
    ): self {
        $account = $patient->user;
        $id = EncryptedId::encode((int) $patient->id);
        $birthDate = $account?->date_of_birth;
        $age = $birthDate->age ?? 0;
        $ageYears = $birthDate === null || $age <= 0 ? null : $age;

        return new self(
            patientId: $id,
            name: PatientHeader::name($account),
            initials: PatientHeader::initials($account),
            age: $ageYears === null ? null : $ageYears.' yrs',
            gender: PatientHeader::gender($account),
            activeCases: PatientHeader::activeCases($cases),
            totalCases: $cases->count(),
            nextAppointment: NextAppointmentData::forAppointment($nextAppointment),
            ageYears: $ageYears,
            genderKey: Gender::tryFromLoose($account?->gender)?->value,
            dateOfBirth: $birthDate?->format('Y-m-d'),
            healthProfileCount: $healthProfileCount,
            fileNo: $patient->file_no,
            isClinicPatient: (bool) $patient->is_clinic_patient,
            isPrivatePatient: (bool) $patient->is_private_patient,
            remindersEnabled: (bool) ($patient->appointment_reminders_enabled ?? true),
            remindersLockedBy: self::remindersLockedBy($patient),
            canRemove: $canRemove,
            activation: new ProfileActivationData(
                canSend: $activation->canSend,
                canResend: $activation->canResend,
                phone: $activation->phone,
            ),
            phone: $account?->phone,
            phoneDisplay: filled($account?->phone) ? app(PhoneDisplayFormatter::class)->format($account->phone) : null,
            email: filled($account?->email) ? (string) $account->email : null,
            links: new ProfileLinksData(
                appointments: '/physio-dashboard/patients/appointments?patient_id='.$id,
                patients: '/physio-dashboard/patients',
            ),
            cases: $cases->map(static fn (Injury $case): ProfileCaseData => ProfileCaseData::forCase($case, $id))->values()->all(),
            bodyAreas: CaseBodyAreas::values(),
        );
    }

    private static function remindersLockedBy(Patient $patient): ?string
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
