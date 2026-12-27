<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\NationalityPreset;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Http\Data\Shared\NationalityData;
use App\Http\Data\Shared\Patients\NextAppointmentData;
use App\Http\Data\Shared\Patients\PatientHeader;
use App\Http\Data\Shared\PhoneCountryData;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Optional;

/**
 * GET /api/physio/patients/{patient}/subjective, and the answer of a save (with `saved`, and after an overview
 * save `requires_handoff_confirmation` and `warning`).
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class SubjectiveInfoData extends Data
{
    /**
     * @param  list<string>  $editable  the identity fields this therapist may change
     * @param  list<PhoneCountryData>  $phoneCountries
     * @param  list<NationalityData>  $nationalities
     */
    public function __construct(
        public string $patientId,
        public SubjectiveReportsAccessData $reportsAccess,
        public string $name,
        public string $initials,
        public ?string $age,
        public ?string $gender,
        public int $activeCases,
        public int $totalCases,
        public ?NextAppointmentData $nextAppointment,
        public ?string $nationality,
        public SubjectiveLinksData $links,
        public SubjectiveFormData $form,
        public string $bloodType,
        public array $phoneCountries,
        public array $nationalities,
        public array $editable,
        /** A PatientIdentityLockReason value: none, locked or shared. */
        public string $lockReason,
        public bool|Optional $saved = new Optional,
        public bool|Optional $requiresHandoffConfirmation = new Optional,
        public string|null|Optional $warning = new Optional,
    ) {}

    /**
     * @param  Collection<int, Injury>  $cases
     * @param  list<string>  $editable
     * @param  'none'|'locked'|'shared'  $lockReason
     * @param  array{saved?: bool, requires_handoff_confirmation?: bool, warning?: string|null}  $result
     */
    public static function forPatient(
        Patient $patient,
        Collection $cases,
        ?AppointmentSchedule $next,
        array $editable,
        string $lockReason = 'none',
        array $result = [],
    ): self {
        $user = $patient->user;
        $encrypted = EncryptedId::encode((int) $patient->id);

        return new self(
            patientId: $encrypted,
            reportsAccess: new SubjectiveReportsAccessData(
                label: match ($patient->reports_access_status) {
                    PatientReportsAccessStatus::Approved => 'Accepted',
                    PatientReportsAccessStatus::Pending => 'Pending',
                    PatientReportsAccessStatus::Declined => 'Declined',
                    default => 'Not requested',
                },
                canResend: $patient->reports_access_status === PatientReportsAccessStatus::Declined
                    && $user?->hasClaimedAccount() === true,
            ),
            name: PatientHeader::name($user),
            initials: PatientHeader::initials($user),
            age: PatientHeader::age($user),
            gender: PatientHeader::gender($user),
            activeCases: PatientHeader::activeCases($cases),
            totalCases: $cases->count(),
            nextAppointment: NextAppointmentData::forAppointment($next),
            nationality: NationalityPreset::displayFor($user?->nationality),
            links: new SubjectiveLinksData(
                profile: '/physio-dashboard/patients/profile?patient_id='.rawurlencode($encrypted).'#section-cases',
                appointments: '/physio-dashboard/patients/appointments?patient_id='.rawurlencode($encrypted),
            ),
            form: SubjectiveFormData::forPatient($patient),
            bloodType: (string) ($user->blood_type ?? ''),
            phoneCountries: PhoneCountryData::options(),
            nationalities: NationalityData::options(),
            editable: $editable,
            lockReason: $lockReason,
            saved: $result['saved'] ?? new Optional,
            requiresHandoffConfirmation: $result['requires_handoff_confirmation'] ?? new Optional,
            warning: array_key_exists('warning', $result) ? $result['warning'] : new Optional,
        );
    }
}
