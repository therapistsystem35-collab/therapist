<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\PatientRecord;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\NationalityPreset;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Patients\Support\PhoneCountryHelper;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Physio subjective info (F10): the header facts, the `profileForm` the two tabs edit, the identity
 * fields this therapist may change, and the phone / nationality pickers. A save answers with it too,
 * plus `saved` (and `warning` when the portal activation message was rate limited).
 *
 * @mixin Patient
 */
final class SubjectiveInfoResource extends JsonResource
{
    /**
     * @param  Collection<int, Injury>  $cases
     * @param  list<string>  $editable
     * @param  array{saved?: bool, requires_handoff_confirmation?: bool, warning?: string|null}  $result
     */
    public function __construct(
        Patient $patient,
        private readonly Collection $cases,
        private readonly ?AppointmentSchedule $next,
        private readonly array $editable,
        private readonly array $result = [],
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
        $user = $patient->user;
        $age = (int) $patient->age;
        $encrypted = EncryptedId::encode((int) $patient->id);

        return [
            'patient_id' => $encrypted,
            'reports_access' => [
                'label' => match ($patient->reports_access_status) {
                    PatientReportsAccessStatus::Approved => 'Accepted',
                    PatientReportsAccessStatus::Pending => 'Pending',
                    PatientReportsAccessStatus::Declined => 'Declined',
                    default => 'Not requested',
                },
                'can_resend' => $patient->reports_access_status === PatientReportsAccessStatus::Declined
                    && $user?->hasClaimedAccount() === true,
            ],
            'name' => trim(implode(' ', array_filter([
                $user?->first_name,
                $user?->last_name,
            ], static fn (?string $part): bool => filled($part)))),
            'age' => $user?->date_of_birth && $age > 0 ? $age.' yrs' : null,
            'gender' => match ($user?->gender) {
                'male' => 'Male',
                'female' => 'Female',
                default => null,
            },
            'nationality' => NationalityPreset::displayFor($user?->nationality),
            'active_cases' => $this->cases->filter(static function (mixed $case): bool {
                $status = $case->status ?? null;
                $value = $status instanceof BackedEnum ? $status->value : $status;

                return (string) $value === 'active';
            })->count(),
            'total_cases' => $this->cases->count(),
            'next_appointment' => $this->next === null ? null : [
                'date' => $this->next->date?->toDateString(),
                'time' => TherapistTimezone::formatTime($this->next),
            ],
            'links' => [
                'profile' => '/physio-dashboard/patients/profile?patient_id='.rawurlencode($encrypted).'#section-cases',
                'appointments' => '/physio-dashboard/patients/appointments?patient_id='.rawurlencode($encrypted),
            ],
            'profileForm' => [
                'first_name' => (string) ($user?->first_name ?? ''),
                'middle_name' => (string) ($user?->middle_name ?? ''),
                'last_name' => (string) ($user?->last_name ?? ''),
                'date_of_birth' => $user?->date_of_birth?->format('Y-m-d') ?? '',
                'gender' => (string) ($user?->gender ?? ''),
                'phone' => (string) ($user?->phone ?? ''),
                'email' => (string) ($user?->email ?? ''),
                'nationality' => (string) ($user?->nationality ?? ''),
                'address' => (string) ($user?->address ?? ''),
                'emergency_contact_name' => (string) ($patient->emergency_contact_name ?? ''),
                'emergency_contact_relation' => (string) ($patient->emergency_contact_relation ?? ''),
                'family_tel' => (string) ($patient->family_tel ?? ''),
                'insurance_provider' => (string) ($patient->insurance_provider ?? ''),
                'insurance_holder_name' => (string) ($patient->insurance_holder_name ?? ''),
                'insurance_phone' => (string) ($patient->insurance_phone ?? ''),
                'profession' => (string) ($patient->profession ?? ''),
                'educational_level' => (string) ($patient->educational_level ?? ''),
                'marital_status' => (string) ($patient->marital_status ?? ''),
                'nb_children' => $patient->nb_children,
                'mother_name' => (string) ($patient->mother_name ?? ''),
                'father_name' => (string) ($patient->father_name ?? ''),
                'first_visit_date' => $patient->first_visit_date?->format('Y-m-d') ?? '',
                'workplace' => (string) ($patient->workplace ?? ''),
                'work_phone' => (string) ($patient->work_phone ?? ''),
                'clinical_note' => (string) ($patient->clinical_note ?? ''),
            ],
            'form_blood_type' => (string) ($user?->blood_type ?? ''),
            'phone_countries' => PhoneCountryHelper::options(),
            'nationalities' => NationalityHelper::options(),
            'editable' => $this->editable,
            ...$this->result,
        ];
    }
}
