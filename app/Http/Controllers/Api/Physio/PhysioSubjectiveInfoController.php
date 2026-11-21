<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\BlankToNull;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Actions\Patient\SavePatientPortalIdentityWithHandoffAction;
use App\Domains\Patients\Actions\Patient\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\DTO\Patient\SavePatientPortalIdentityWithHandoffData;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Enums\PortalIdentitySaveMode;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Patients\Enums\PatientIdentityLockReason;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Patients\Services\RecentPatientsService;
use App\Domains\Patients\Support\PatientProfileSectionAttributes;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\Physio\PatientRecord\SubjectiveHandoffResource;
use App\Http\Resources\Physio\PatientRecord\SubjectiveInfoResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Physio subjective info (F10). Uses the domain profile actions.
 * Field names stay profileForm.* so a 422 matches the form. A save answers with the refreshed
 * page plus `saved`, or with the guardian handoff copy when that needs a confirmation first.
 */
final class PhysioSubjectiveInfoController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly PatientIdentityService $identity,
        private readonly UpdatePatientProfileDetailsAction $profileDetails,
        private readonly SavePatientPortalIdentityWithHandoffAction $overviewSave,
        private readonly InjuryService $injuries,
        private readonly AppointmentRepository $appointments,
        private readonly PatientRepository $patients,
    ) {}

    public function show(string $patient, RecentPatientsService $recent): JsonResponse
    {
        $record = $this->records->patient($patient);
        $recent->record((int) auth()->id(), (int) $record->id);

        return $this->page($record)->response();
    }

    public function updateOverview(Request $request, string $patient): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
        $this->blankToNull($request, [
            'first_name', 'middle_name', 'last_name', 'date_of_birth', 'gender', 'phone', 'email',
            'nationality', 'address', 'emergency_contact_name', 'emergency_contact_relation',
            'family_tel', 'insurance_provider', 'insurance_holder_name', 'insurance_phone',
        ]);
        $this->normalizePhones($request, ['phone', 'family_tel', 'insurance_phone']);

        $request->validate(
            UpdatePhysioPatientProfileRules::subjectiveOverviewRules(),
            UpdatePhysioPatientProfileRules::messages(),
        );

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

            return $this->page($record->fresh('user') ?? $record, ['saved' => true])->response();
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
            return (new SubjectiveHandoffResource($record, $this->patients->firstActiveGuardianLinkForPatient((int) $record->id)))->response();
        }

        return $this->page($record->fresh('user') ?? $record, [
            'saved' => true,
            'requires_handoff_confirmation' => false,
            'warning' => $result->activationRateLimitMessage,
        ])->response();
    }

    public function updateClinical(Request $request, string $patient): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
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

        $this->profileDetails->executeAttributes($record, PatientProfileSectionAttributes::onlyAllowed([
            'profession' => $form['profession'] ?? null,
            'educational_level' => $form['educational_level'] ?? null,
            'marital_status' => $form['marital_status'] ?? null,
            'nb_children' => BlankToNull::int($form['nb_children'] ?? null),
            'mother_name' => $form['mother_name'] ?? null,
            'father_name' => $form['father_name'] ?? null,
            'first_visit_date' => $form['first_visit_date'] ?? null,
            'workplace' => $form['workplace'] ?? null,
            'work_phone' => $form['work_phone'] ?? null,
            'clinical_note' => $form['clinical_note'] ?? null,
        ]));

        return $this->page($record->fresh('user') ?? $record, ['saved' => true])->response();
    }

    /**
     * @param  array{saved?: bool, requires_handoff_confirmation?: bool, warning?: string|null}  $result
     */
    private function page(Patient $patient, array $result = []): SubjectiveInfoResource
    {
        $user = $patient->user;
        $access = $user === null
            ? null
            : $this->identity->editableFieldsFor($user, $this->actor());

        return new SubjectiveInfoResource(
            $patient,
            cases: $user === null ? collect() : $this->injuries->listForPatient((int) $user->id, (int) auth()->id()),
            next: $this->appointments->nextForPatient((int) $patient->id),
            editable: $access === null ? [] : array_keys($access->basisByField),
            lockReason: ($access?->lockReason ?? PatientIdentityLockReason::None)->value,
            result: $result,
        );
    }

    /**
     * @param  list<string>  $keys
     */
    private function blankToNull(Request $request, array $keys): void
    {
        $request->merge([
            ...BlankToNull::keys($request->only('form_blood_type'), ['form_blood_type']),
            'profileForm' => BlankToNull::keys((array) $request->input('profileForm', []), $keys),
        ]);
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
        $access = $this->identity->editableFieldsFor($user, $this->actor());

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

            abort_unless($access->canEdit($field), 403);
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

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
