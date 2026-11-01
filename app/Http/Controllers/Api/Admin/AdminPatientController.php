<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Core\Support\EncryptedId;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\Actions\Admin\UpdateGuardianContactAction;
use App\Domains\Patients\Actions\RemoveGuardianRelationshipAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\DTO\Patient\AdminUpdateGuardianContactData;
use App\Domains\Patients\DTO\Patient\AdminUpdatePatientIdentityData;
use App\Domains\Patients\DTO\RemoveGuardianRelationshipData;
use App\Domains\Patients\Enums\BloodType;
use App\Domains\Patients\Enums\NationalityPreset;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Patients\Support\AdminPatientSearchRateLimiter;
use App\Domains\Patients\Support\NationalityHelper;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\NameCasing;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Admin patients directory and detail (Filament Patients + PatientDetail + AdminPatientModal).
 */
final class AdminPatientController
{
    public function index(Request $request, AdminPatientService $patients): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'therapist_search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'case_status' => ['sometimes', 'string', 'in:all,open,closed'],
            'account_status' => ['sometimes', 'string', 'in:all,active,disabled'],
        ]);

        $search = $this->text($validated['search'] ?? null);
        $therapistSearch = $this->text($validated['therapist_search'] ?? null);

        if (($search !== null || $therapistSearch !== null) && ! AdminPatientSearchRateLimiter::attempt()) {
            return response()->json(['message' => 'Please wait a moment before searching again.'], 429);
        }

        $case = (string) ($validated['case_status'] ?? 'all');
        $account = (string) ($validated['account_status'] ?? 'all');
        $page = $patients->list(new AdminPatientFilterData(
            search: $search,
            therapistSearch: $therapistSearch,
            caseStatusFilter: in_array($case, ['open', 'closed'], true) ? $case : null,
            accountStatusFilter: in_array($account, ['active', 'disabled'], true) ? $account : null,
        ), 25, (int) ($validated['page'] ?? 1));

        $phones = app(PhoneDisplayFormatter::class);

        return response()->json([
            'data' => collect($page->items())->map(function (User $user) use ($phones): array {
                $record = $user->patients->first();
                $therapist = $record?->therapist;
                $profile = $therapist?->therapistProfile;
                $guardianPhone = $record?->guardianLinks->first()?->guardianUser?->phone;
                $usesGuardianPhone = blank($user->phone) && filled($guardianPhone);
                $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

                return [
                    'id' => $record !== null ? EncryptedId::encode((int) $record->id) : null,
                    'name' => $name !== '' ? $name : '—',
                    'initials' => $user->initials() !== '' ? $user->initials() : '—',
                    'file_no' => $record?->file_no ?? '—',
                    'email' => $user->email ?? '—',
                    'phone_display' => $phones->format($usesGuardianPhone ? $guardianPhone : $user->phone, '—'),
                    'phone_kind' => $usesGuardianPhone ? 'Guardian' : null,
                    'case_status' => (bool) ($user->has_open_case ?? false) ? 'Open' : 'Closed',
                    'case_variant' => (bool) ($user->has_open_case ?? false) ? 'warning' : 'neutral',
                    'is_active' => (bool) $user->is_active,
                    'relationship_count' => $user->patients->count(),
                    'therapist' => $therapist === null ? null : [
                        'id' => $profile !== null ? EncryptedId::encode((int) $profile->id) : null,
                        'name' => trim(($therapist->first_name ?? '').' '.($therapist->last_name ?? '')),
                        'type' => $profile?->type?->value,
                    ],
                ];
            })->values()->all(),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
            'stats' => $patients->stats(),
            'phone_countries' => PhoneCountryHelper::options(),
        ]);
    }

    public function therapists(Request $request, TherapistUserSelectRepository $therapists): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);
        $validated = $request->validate(['q' => ['required', 'string', 'max:100']]);

        $rows = collect($therapists->suggestTherapistsForAdminFilter($validated['q']))
            ->map(static function (array $row): array {
                return [
                    'id' => EncryptedId::encode((int) $row['profile_id']),
                    'name' => $row['name'],
                    'type' => $row['type'] ?? null,
                ];
            })
            ->all();

        return response()->json(['data' => $rows]);
    }

    public function search(Request $request, AdminPatientService $patients): JsonResponse
    {
        Gate::authorize('create', Patient::class);

        if (! AdminPatientSearchRateLimiter::attempt()) {
            return response()->json(['message' => 'Please wait a moment before searching again.'], 429);
        }

        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'min:4'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date'],
            'email' => ['nullable', 'string', 'max:255'],
        ], [
            'phone.min' => 'Enter at least 4 digits of phone number to search.',
        ]);

        $criteria = [
            'phone' => (string) ($validated['phone'] ?? ''),
            'firstName' => (string) ($validated['first_name'] ?? ''),
            'lastName' => (string) ($validated['last_name'] ?? ''),
            'dob' => (string) ($validated['date_of_birth'] ?? ''),
            'email' => (string) ($validated['email'] ?? ''),
        ];

        if (! $patients->hasSufficientSearchCriteria($criteria)) {
            throw ValidationException::withMessages(['phone' => $patients->insufficientSearchCriteriaMessage()]);
        }

        $result = $patients->searchUsersForCreate($criteria);

        return response()->json([
            'data' => [
                'state' => $result['state'],
                'results' => array_map(static function (array $row): array {
                    unset($row['user_id']);

                    return [
                        'id' => $row['encrypted_user_id'],
                        'name' => $row['full_name'],
                        'initials' => $row['initials'],
                        'phone' => $row['phone'],
                        'email' => $row['email'],
                        'dob' => $row['dob'],
                    ];
                }, $result['results']),
            ],
        ]);
    }

    public function store(Request $request, AdminCreatePatientAction $action): JsonResponse
    {
        $existing = is_string($request->input('existing_user_id')) && $request->input('existing_user_id') !== ''
            ? EncryptedId::decode((string) $request->input('existing_user_id'))
            : null;

        Gate::authorize($existing !== null ? 'link' : 'create', Patient::class);

        $validated = $request->validate([
            'first_name' => PersonNameRules::required(),
            'last_name' => PersonNameRules::required(),
            'middle_name' => PersonNameRules::optional(),
            'date_of_birth' => ['required', 'date', 'before:today'],
            'gender' => ['required', 'in:male,female'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => PhoneNumberRules::optional(),
            'therapist_id' => ['required', 'string'],
            'is_clinic_patient' => ['sometimes', 'boolean'],
            'is_private_patient' => ['sometimes', 'boolean'],
            'guardian_first_name' => PersonNameRules::optional(),
            'guardian_last_name' => PersonNameRules::optional(),
            'guardian_phone' => PhoneNumberRules::optional(),
            'guardian_relationship' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        $clinic = (bool) ($validated['is_clinic_patient'] ?? true);
        $private = (bool) ($validated['is_private_patient'] ?? false);

        if (! $clinic && ! $private) {
            throw ValidationException::withMessages(['is_clinic_patient' => 'Choose a clinic or private patient.']);
        }

        $phones = app(PhoneE164Normalizer::class);

        try {
            $user = $action->execute(new AdminCreatePatientData(
                phone: $phones->format((string) ($validated['phone'] ?? '')),
                firstName: NameCasing::format($validated['first_name']) ?? $validated['first_name'],
                lastName: NameCasing::format($validated['last_name']) ?? $validated['last_name'],
                middleName: isset($validated['middle_name']) ? NameCasing::format($validated['middle_name']) : null,
                dateOfBirth: $validated['date_of_birth'],
                gender: $validated['gender'],
                email: $validated['email'] ?? null,
                therapistProfileId: EncryptedId::decode($validated['therapist_id']),
                existingUserId: $existing,
                guardianFirstName: $validated['guardian_first_name'] ?? null,
                guardianLastName: $validated['guardian_last_name'] ?? null,
                guardianPhone: $phones->format((string) ($validated['guardian_phone'] ?? '')),
                guardianRelationship: $validated['guardian_relationship'] ?? null,
                password: $validated['password'] ?? null,
                isClinicPatient: $clinic,
                isPrivatePatient: $private,
            ));
        } catch (PatientPracticeSettingRequiredException|PatientContactRequiredException|PatientLimitExceededException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        $created = Patient::query()->where('user_id', $user->id)->latest('id')->first();
        abort_if($created === null, 500);

        return response()->json(['data' => ['id' => EncryptedId::encode((int) $created->id)]], 201);
    }

    public function show(string $patient, AdminPatientService $patients, PatientPortalService $portal): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('view', $record);
        $user = $patients->find((int) $record->id);
        $badge = $portal->resolvePortalAccessBadge((int) $record->id);
        $context = $portal->activationContext((int) $record->id);
        $phones = app(PhoneDisplayFormatter::class);
        $therapist = $record->therapist;
        $profile = $therapist?->therapistProfile;

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $record->id),
                'name' => trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: '—',
                'initials' => $user->initials() !== '' ? $user->initials() : '—',
                'file_no' => $record->file_no ?? '—',
                'is_active' => (bool) $user->is_active,
                'date_of_birth' => $user->date_of_birth?->format('M d, Y'),
                'age' => $user->date_of_birth?->age,
                'gender' => match (strtolower((string) ($user->gender ?? ''))) {
                    'male' => 'Male',
                    'female' => 'Female',
                    default => $user->gender ?: '—',
                },
                'phone_display' => $phones->format($user->phone, '—'),
                'email' => $user->email,
                'nationality' => NationalityPreset::displayFor($user->nationality) ?? '—',
                'blood_type' => $user->blood_type ?: '—',
                'address' => $user->address ?: '—',
                'created_on' => $record->created_at?->format('M d, Y'),
                'last_login_at' => $user->last_login_at?->format('M j, Y · g:i A') ?? '—',
                'discipline' => $profile?->type?->value,
                'therapist' => $therapist === null ? null : [
                    'id' => $profile !== null ? EncryptedId::encode((int) $profile->id) : null,
                    'name' => trim(($therapist->first_name ?? '').' '.($therapist->last_name ?? '')),
                ],
                'portal' => [
                    'badge' => $badge->value,
                    'can_send' => $context !== null && $context->showSection && trim($context->phone) !== '',
                    'phone' => $context?->phone ?? '',
                ],
                'edit' => [
                    'first_name' => (string) ($user->first_name ?? ''),
                    'last_name' => (string) ($user->last_name ?? ''),
                    'middle_name' => (string) ($user->middle_name ?? ''),
                    'date_of_birth' => $user->date_of_birth?->format('Y-m-d') ?? '',
                    'gender' => strtolower((string) ($user->gender ?? '')),
                    'email' => (string) ($user->email ?? ''),
                    'phone' => (string) ($user->phone ?? ''),
                    'nationality' => (string) ($user->nationality ?? ''),
                    'blood_type' => (string) ($user->blood_type ?? ''),
                    'address' => (string) ($user->address ?? ''),
                ],
                'guardians' => $patients->listGuardianLinks((int) $record->id)->map(static function ($link) use ($phones): array {
                    $guardian = $link->guardianUser;

                    return [
                        'id' => EncryptedId::encode((int) $link->id),
                        'name' => trim((string) ($guardian?->first_name ?? '').' '.(string) ($guardian?->last_name ?? '')),
                        'phone_display' => $phones->format($guardian?->phone, '—'),
                        'relationship' => (string) $link->relationship,
                        'edit' => [
                            'first_name' => (string) ($guardian?->first_name ?? ''),
                            'last_name' => (string) ($guardian?->last_name ?? ''),
                            'phone' => (string) ($guardian?->phone ?? ''),
                            'relationship' => (string) $link->relationship,
                        ],
                    ];
                })->values()->all(),
                'phone_countries' => PhoneCountryHelper::options(),
                'blood_types' => BloodType::values(),
            ],
        ]);
    }

    public function update(Request $request, string $patient, AdminPatientService $patients, AdminResetUserPasswordAction $passwords): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        $user = $patients->find((int) $record->id);
        $phones = app(PhoneE164Normalizer::class);
        $payload = $request->all();
        $payload['phone'] = $phones->format((string) ($payload['phone'] ?? '')) ?? '';

        $validated = $request->merge($payload)->validate([
            'first_name' => PersonNameRules::required(),
            'last_name' => PersonNameRules::required(),
            'middle_name' => PersonNameRules::optional(),
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['nullable', 'in:male,female'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => PhoneNumberRules::optional(),
            'nationality' => ['nullable', 'string', NationalityHelper::validationRule()],
            'blood_type' => ['nullable', 'string', Rule::in(BloodType::values())],
            'address' => ['nullable', 'string', 'max:500'],
            'password' => ['nullable', 'string', 'min:8'],
            'password_confirmation' => ['nullable', 'string', 'same:password', 'required_with:password'],
        ], [
            'phone.regex' => PhoneNumberRules::invalidMessage(),
            'password.min' => 'Password must be at least 8 characters.',
            'password_confirmation.same' => 'Password confirmation does not match.',
            'password_confirmation.required_with' => 'Please confirm the new password.',
        ]);

        try {
            $patients->updateIdentity((int) $user->id, new AdminUpdatePatientIdentityData(
                firstName: NameCasing::format($validated['first_name']) ?? $validated['first_name'],
                lastName: NameCasing::format($validated['last_name']) ?? $validated['last_name'],
                middleName: ($validated['middle_name'] ?? '') !== '' ? NameCasing::format($validated['middle_name']) : null,
                dateOfBirth: ($validated['date_of_birth'] ?? '') !== '' ? $validated['date_of_birth'] : null,
                gender: ($validated['gender'] ?? '') !== '' ? $validated['gender'] : null,
                email: ($validated['email'] ?? '') !== '' ? $validated['email'] : null,
                phone: ($validated['phone'] ?? '') !== '' ? $validated['phone'] : null,
                nationality: ($validated['nationality'] ?? '') !== '' ? $validated['nationality'] : null,
                bloodType: ($validated['blood_type'] ?? '') !== '' ? $validated['blood_type'] : null,
                address: ($validated['address'] ?? '') !== '' ? $validated['address'] : null,
            ), (int) $record->id);
        } catch (RuntimeException $exception) {
            $field = str_contains(strtolower($exception->getMessage()), 'phone') ? 'phone' : 'email';
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }

        $password = trim((string) ($validated['password'] ?? ''));

        if ($password !== '') {
            $passwords->execute($user, $password);
        }

        return response()->json(['data' => ['updated' => true, 'password_reset' => $password !== '']]);
    }

    public function active(Request $request, string $patient, AdminPatientService $patients): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $patients->setActiveStatus((int) $record->id, (bool) $validated['is_active']);

        return response()->json(['data' => ['is_active' => (bool) $validated['is_active']]]);
    }

    public function unlink(Request $request, string $patient, AdminPatientService $patients): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('unlink', $record);
        $request->validate(['confirm' => ['required', 'in:DELETE']]);

        try {
            $patients->unlinkPatientRelationship((int) $record->id, (int) auth()->id());
        } catch (PatientHasClinicalDataException|PatientHasClaimedAccountException $exception) {
            throw ValidationException::withMessages(['confirm' => $exception->getMessage()]);
        }

        return response()->json(['data' => ['unlinked' => true]]);
    }

    public function deletion(string $patient, AdminPatientService $patients): JsonResponse
    {
        $record = $this->patient($patient, withTrashed: true);
        Gate::authorize('forceDelete', $record);
        $summary = $patients->describeHardDeleteImpact((int) $record->id);
        $payload = $summary->toArray();
        unset($payload['user_id']);

        return response()->json([
            'data' => [
                'lines' => $summary->toSummaryLines(),
                'requires_guardian_ack' => $summary->isGuardianOfOthers(),
                'summary' => $payload,
            ],
        ]);
    }

    public function destroy(Request $request, string $patient, AdminPatientService $patients): JsonResponse
    {
        $record = $this->patient($patient, withTrashed: true);
        Gate::authorize('forceDelete', $record);
        $validated = $request->validate([
            'confirm' => ['required', 'in:DELETE'],
            'guardian_ack' => ['sometimes', 'boolean'],
        ]);
        $summary = $patients->describeHardDeleteImpact((int) $record->id);

        if ($summary->isGuardianOfOthers() && ! ($validated['guardian_ack'] ?? false)) {
            throw ValidationException::withMessages(['guardian_ack' => 'Confirm that this person is a guardian of other patients.']);
        }

        $patients->hardDeletePatient((int) $record->id, (int) auth()->id());

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function activation(Request $request, string $patient, PatientPortalService $portal): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        Gate::authorize('create', AccountActivationToken::class);
        $validated = $request->validate(['phone' => PhoneNumberRules::required()]);

        if ($portal->activationTargetHasClaimedAccount((int) $record->id)) {
            throw ValidationException::withMessages(['phone' => 'This account has already been activated.']);
        }

        try {
            $sent = $portal->sendActivationLink((int) $record->id, trim((string) $validated['phone']), (int) auth()->id());
        } catch (ActivationRateLimitException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        if (! $sent) {
            throw ValidationException::withMessages(['phone' => 'This account has already been activated.']);
        }

        return response()->json(['data' => ['sent' => true]]);
    }

    public function updateGuardian(Request $request, string $patient, string $guardian, UpdateGuardianContactAction $action): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        $payload = $request->all();
        $payload['phone'] = app(PhoneE164Normalizer::class)->format((string) ($payload['phone'] ?? '')) ?? '';
        $validated = validator($payload, [
            'first_name' => PersonNameRules::required(),
            'last_name' => PersonNameRules::required(),
            'phone' => PhoneNumberRules::required(),
            'relationship' => ['required', 'string', 'max:100'],
        ], ['phone.regex' => PhoneNumberRules::invalidMessage()])->validate();

        try {
            $action->execute(new AdminUpdateGuardianContactData(
                guardianPatientId: EncryptedId::decode($guardian),
                firstName: NameCasing::format($validated['first_name']) ?? $validated['first_name'],
                lastName: NameCasing::format($validated['last_name']) ?? $validated['last_name'],
                phone: $validated['phone'],
                relationship: trim($validated['relationship']),
            ), (int) $record->id, (int) auth()->id());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        return response()->json(['data' => ['updated' => true]]);
    }

    public function destroyGuardian(string $patient, string $guardian, RemoveGuardianRelationshipAction $action): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        $action->execute(new RemoveGuardianRelationshipData(
            guardianPatientId: EncryptedId::decode($guardian),
            actorUserId: (int) auth()->id(),
        ));

        return response()->json(['data' => ['removed' => true]]);
    }

    private function patient(string $encrypted, bool $withTrashed = false): Patient
    {
        $query = $withTrashed ? Patient::withTrashed() : Patient::query();
        $record = $query->find(EncryptedId::decode($encrypted));
        abort_if($record === null, 404);

        return $record;
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
