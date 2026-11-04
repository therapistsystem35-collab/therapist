<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Actions\Patient\SavePatientPortalIdentityWithHandoffAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\DTO\Patient\SavePatientPortalIdentityWithHandoffData;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Enums\NationalityPreset;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Enums\PortalIdentitySaveMode;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Patients\Support\PatientProfileSectionAttributes;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Resources\Physio\SubjectiveInfoResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Physio subjective info (F10). Uses the domain profile actions.
 * Field names stay profileForm.* so a 422 matches the Blade form.
 */
final class PhysioSubjectiveInfoController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly PatientIdentityService $identity,
        private readonly UpdatePatientProfileDetailsAction $profileDetails,
        private readonly SavePatientPortalIdentityWithHandoffAction $overviewSave,
        private readonly InjuryService $injuries,
    ) {}

    public function show(string $patient): JsonResponse
    {
        return $this->json($this->payload($this->patient($patient)));
    }

    public function updateOverview(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, update: true);
        $this->blankToNull($request, [
            'first_name', 'middle_name', 'last_name', 'date_of_birth', 'gender', 'phone', 'email',
            'nationality', 'address', 'emergency_contact_name', 'emergency_contact_relation',
            'family_tel', 'insurance_provider', 'insurance_holder_name', 'insurance_phone',
        ]);
        $this->normalizePhones($request, ['phone', 'family_tel', 'insurance_phone']);

        $request->validate(array_merge(
            UpdatePhysioPatientProfileRules::patientContactRules(),
            UpdatePhysioPatientProfileRules::insuranceRules(),
            UpdatePhysioPatientProfileRules::portalPatientIdentityRules(),
        ), UpdatePhysioPatientProfileRules::messages());

        $form = (array) $request->input('profileForm', []);
        $attributes = PatientProfileSectionAttributes::onlyAllowed([
            'emergency_contact_name' => $form['emergency_contact_name'] ?? null,
            'emergency_contact_relation' => $form['emergency_contact_relation'] ?? null,
            'family_tel' => $form['family_tel'] ?? null,
            'insurance_provider' => $form['insurance_provider'] ?? null,
            'insurance_holder_name' => $form['insurance_holder_name'] ?? null,
            'insurance_phone' => $form['insurance_phone'] ?? null,
        ]);

        $user = $record->user;
        if ($user === null) {
            $this->profileDetails->executeAttributes($record, $attributes);

            return $this->json($this->payload($record->fresh('user') ?? $record) + ['saved' => true]);
        }

        $result = $this->overviewSave->execute(new SavePatientPortalIdentityWithHandoffData(
            patientId: (int) $record->id,
            userId: (int) $user->id,
            actorUserId: (int) $request->user()->id,
            actorRole: UserRole::Therapist->value,
            mode: PortalIdentitySaveMode::Overview,
            skipHandoffConfirm: $request->boolean('confirm_handoff'),
            identity: $this->identityData(
                $user,
                $form,
                $request->exists('form_blood_type') ? (string) $request->input('form_blood_type', '') : null,
            ),
            overviewProfileAttributes: $attributes,
        ));

        if ($result->requiresHandoffConfirmation) {
            return response()->json([
                'saved' => false,
                'requires_handoff_confirmation' => true,
                'handoff' => $this->handoffCopy($record),
            ]);
        }

        return $this->json($this->payload($record->fresh('user') ?? $record) + [
            'saved' => true,
            'requires_handoff_confirmation' => false,
            'warning' => $result->activationRateLimitMessage,
        ]);
    }

    public function updateClinical(Request $request, string $patient): JsonResponse
    {
        $record = $this->patient($patient, update: true);
        $this->blankToNull($request, [
            'profession', 'educational_level', 'marital_status', 'nb_children', 'mother_name',
            'father_name', 'first_visit_date', 'workplace', 'work_phone', 'clinical_note',
        ]);
        $this->normalizePhones($request, ['work_phone']);

        $request->validate(
            UpdatePhysioPatientProfileRules::clinicalIntakeRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );

        $form = (array) $request->input('profileForm', []);
        $children = $form['nb_children'] ?? null;

        $this->profileDetails->executeAttributes($record, PatientProfileSectionAttributes::onlyAllowed([
            'profession' => $form['profession'] ?? null,
            'educational_level' => $form['educational_level'] ?? null,
            'marital_status' => $form['marital_status'] ?? null,
            'nb_children' => $children === null || $children === '' ? null : (int) $children,
            'mother_name' => $form['mother_name'] ?? null,
            'father_name' => $form['father_name'] ?? null,
            'first_visit_date' => $form['first_visit_date'] ?? null,
            'workplace' => $form['workplace'] ?? null,
            'work_phone' => $form['work_phone'] ?? null,
            'clinical_note' => $form['clinical_note'] ?? null,
        ]));

        return $this->json($this->payload($record->fresh('user') ?? $record) + ['saved' => true]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function json(array $payload): JsonResponse
    {
        return response()->json((new SubjectiveInfoResource($payload))->resolve(request()));
    }

    private function patient(string $encrypted, bool $update = false): Patient
    {
        $id = EncryptedId::decode($encrypted);
        $this->guard->authorizePatientOwnership($id, (int) auth()->id());

        $patient = $this->patients->findForTherapist($id, (int) auth()->id());
        abort_if($patient === null, 404);
        $patient->loadMissing('user');
        $this->authorizePatient($patient, $update ? 'update' : 'view');

        return $patient;
    }

    private function authorizePatient(Patient $patient, string $ability): void
    {
        abort_unless(auth()->user()?->can($ability, $patient) ?? false, 403);
    }

    /**
     * @param  list<string>  $keys
     */
    private function blankToNull(Request $request, array $keys): void
    {
        $form = (array) $request->input('profileForm', []);

        foreach ($keys as $key) {
            if (($form[$key] ?? null) === '') {
                $form[$key] = null;
            }
        }

        if ($request->input('form_blood_type') === '') {
            $request->merge(['form_blood_type' => null]);
        }

        $request->merge(['profileForm' => $form]);
    }

    /**
     * @param  list<string>  $keys
     */
    private function normalizePhones(Request $request, array $keys): void
    {
        $form = (array) $request->input('profileForm', []);
        $normalizer = app(PhoneE164Normalizer::class);

        foreach ($keys as $key) {
            $value = $form[$key] ?? null;
            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $form[$key] = $normalizer->format($value) ?? $value;
        }

        $request->merge(['profileForm' => $form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    private function identityData(User $user, array $form, ?string $bloodType): ?UpdateSharedPatientIdentityData
    {
        $submitted = [
            'first_name' => array_key_exists('first_name', $form) ? (string) $form['first_name'] : null,
            'last_name' => array_key_exists('last_name', $form) ? (string) $form['last_name'] : null,
            'middle_name' => array_key_exists('middle_name', $form) ? (string) $form['middle_name'] : null,
            'date_of_birth' => array_key_exists('date_of_birth', $form) ? (string) $form['date_of_birth'] : null,
            'gender' => array_key_exists('gender', $form) ? strtolower((string) $form['gender']) : null,
            'phone' => array_key_exists('phone', $form) ? (string) $form['phone'] : null,
            'email' => array_key_exists('email', $form) ? (string) $form['email'] : null,
            'nationality' => array_key_exists('nationality', $form) ? (string) $form['nationality'] : null,
            'blood_type' => $bloodType,
            'address' => array_key_exists('address', $form) ? (string) $form['address'] : null,
        ];

        $payload = [];

        foreach ($submitted as $field => $value) {
            if ($value === null) {
                $payload[$field] = null;

                continue;
            }

            $original = $field === 'date_of_birth'
                ? (string) ($user->date_of_birth?->format('Y-m-d') ?? '')
                : (string) ($user->{$field} ?? '');

            if ($value === $original) {
                $payload[$field] = null;

                continue;
            }

            abort_unless($this->identity->canTherapistEditIdentityField($user, $field), 403);
            $payload[$field] = $value;
        }

        $data = new UpdateSharedPatientIdentityData(
            firstName: $payload['first_name'],
            lastName: $payload['last_name'],
            middleName: $payload['middle_name'],
            dateOfBirth: $payload['date_of_birth'],
            gender: $payload['gender'],
            phone: $payload['phone'],
            email: $payload['email'],
            nationality: $payload['nationality'],
            bloodType: $payload['blood_type'],
            address: $payload['address'],
        );

        $empty = $data->firstName === null && $data->lastName === null && $data->middleName === null
            && $data->dateOfBirth === null && $data->gender === null && $data->phone === null
            && $data->email === null && $data->nationality === null && $data->bloodType === null
            && $data->address === null;

        return $empty ? null : $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Patient $patient): array
    {
        $user = $patient->user;
        $cases = $user === null
            ? collect()
            : $this->injuries->listForPatient((int) $user->id, (int) auth()->id());
        $next = $patient->appointments()
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->whereDate('date', '>=', now()->toDateString())
            ->orderBy('date')
            ->orderBy('time')
            ->first();
        $age = (int) $patient->age;
        $encrypted = EncryptedId::encode((int) $patient->id);

        return [
            'patient_id' => $encrypted,
            'reports_access' => $this->reportsAccess($patient),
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
            'active_cases' => $cases->filter(function (mixed $case): bool {
                $status = $case->status ?? null;
                $value = $status instanceof \BackedEnum ? $status->value : $status;

                return (string) $value === 'active';
            })->count(),
            'total_cases' => $cases->count(),
            'next_appointment' => $next === null ? null : [
                'date' => $next->date?->toDateString(),
                'time' => TherapistTimezone::formatTime($next),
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
            'editable' => $user === null ? [] : array_values(array_filter(
                PatientIdentityService::SHARED_IDENTITY_FIELDS,
                fn (string $field): bool => $this->identity->canTherapistEditIdentityField($user, $field),
            )),
        ];
    }

    /**
     * @return array{guardian_name: string, relationship: string, patient_name: string}
     */
    /**
     * @return array{label: string, can_resend: bool}
     */
    private function reportsAccess(Patient $patient): array
    {
        return [
            'label' => match ($patient->reports_access_status) {
                PatientReportsAccessStatus::Approved => 'Accepted',
                PatientReportsAccessStatus::Pending => 'Pending',
                PatientReportsAccessStatus::Declined => 'Declined',
                default => 'Not requested',
            },
            'can_resend' => $patient->reports_access_status === PatientReportsAccessStatus::Declined
                && $patient->user?->hasClaimedAccount() === true,
        ];
    }

    private function handoffCopy(Patient $patient): array
    {
        $link = GuardianPatient::query()->active()->where('patient_id', $patient->id)->with('guardianUser')->first();
        $guardian = $link?->guardianUser;

        return [
            'guardian_name' => trim(implode(' ', array_filter([
                $guardian?->first_name,
                $guardian?->last_name,
            ]))) ?: 'The guardian',
            'relationship' => (string) ($link?->relationship ?? 'guardian'),
            'patient_name' => trim(implode(' ', array_filter([
                $patient->user?->first_name,
                $patient->user?->last_name,
            ]))) ?: 'This patient',
        ];
    }
}
