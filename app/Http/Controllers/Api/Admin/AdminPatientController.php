<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Core\Support\BlankToNull;
use App\Core\Support\EncryptedId;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\Actions\Admin\UpdateGuardianContactAction;
use App\Domains\Patients\Actions\Patient\CheckPatientPhoneDuplicateAction;
use App\Domains\Patients\Actions\RemoveGuardianRelationshipAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\DTO\Patient\AdminUpdateGuardianContactData;
use App\Domains\Patients\DTO\Patient\AdminUpdatePatientIdentityData;
use App\Domains\Patients\DTO\Patient\CheckPatientPhoneDuplicateData;
use App\Domains\Patients\DTO\RemoveGuardianRelationshipData;
use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;
use App\Domains\Patients\Exceptions\GuardianPhoneRefusedException;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\AdminPatientRepository;
use App\Domains\Patients\Requests\AdminPatientIdentityRules;
use App\Domains\Patients\Requests\AdminPatientRules;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Patients\Support\AdminPatientSearchRateLimiter;
use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Patients\Support\PatientUniqueConstraint;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Domains\Users\Support\NameCasing;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Resources\Admin\Patients\AdminPatientDeletionResource;
use App\Http\Resources\Admin\Patients\AdminPatientDetailResource;
use App\Http\Resources\Admin\Patients\AdminPatientRowResource;
use App\Http\Resources\Admin\Patients\AdminPatientSearchResource;
use App\Http\Resources\Admin\Patients\AdminPatientTherapistOptionResource;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Admin patients directory and detail.
 */
final class AdminPatientController
{
    private const string SEARCH_THROTTLED = 'Please wait a moment before searching again.';

    private const string ALREADY_LOGGED_IN = 'This patient has already logged in.';

    public function __construct(
        private readonly AdminPatientRepository $records,
    ) {}

    public function index(Request $request, AdminPatientService $patients): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);

        $validated = $request->validate(AdminPatientRules::list());

        $search = BlankToNull::string($validated['search'] ?? null);
        $therapistSearch = BlankToNull::string($validated['therapist_search'] ?? null);

        if (($search !== null || $therapistSearch !== null) && ! AdminPatientSearchRateLimiter::attempt()) {
            abort(429, self::SEARCH_THROTTLED);
        }

        $case = (string) ($validated['case_status'] ?? 'all');
        $account = (string) ($validated['account_status'] ?? 'all');
        $page = $patients->list(new AdminPatientFilterData(
            search: $search,
            therapistSearch: $therapistSearch,
            caseStatusFilter: in_array($case, ['open', 'closed'], true) ? $case : null,
            accountStatusFilter: in_array($account, ['active', 'disabled'], true) ? $account : null,
        ), 25, (int) ($validated['page'] ?? 1));

        return AdminPatientRowResource::collection(collect($page->items()))
            ->additional([
                'meta' => NumberedPageMeta::of($page),
                'stats' => $patients->stats(),
                'phone_countries' => PhoneCountryHelper::options(),
            ])
            ->response();
    }

    public function therapists(Request $request, TherapistUserSelectRepository $therapists): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);
        $validated = $request->validate(AdminPatientRules::therapists());

        $term = trim((string) ($validated['q'] ?? ''));

        // No term: the whole active list, as the Filament add-patient combobox filters it in the browser.
        return AdminPatientTherapistOptionResource::collection(collect(
            $term === '' ? $therapists->activeTherapistsForPatientAssignCombobox() : $therapists->suggestTherapistsForAdminFilter($term),
        ))->response();
    }

    public function search(Request $request, AdminPatientService $patients): JsonResponse
    {
        Gate::authorize('create', Patient::class);

        if (! AdminPatientSearchRateLimiter::attempt()) {
            abort(429, self::SEARCH_THROTTLED);
        }

        $validated = $request->validate(AdminPatientRules::search(), AdminPatientRules::searchMessages());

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

        return (new AdminPatientSearchResource($patients->searchUsersForCreate($criteria)))->response();
    }

    public function store(Request $request, AdminCreatePatientAction $action, CheckPatientPhoneDuplicateAction $phoneDuplicates, TherapistUserSelectRepository $therapists): JsonResponse
    {
        $existing = is_string($request->input('existing_user_id')) && $request->input('existing_user_id') !== ''
            ? EncryptedId::decode((string) $request->input('existing_user_id'))
            : null;

        Gate::authorize($existing !== null ? 'link' : 'create', Patient::class);

        $validated = $request->validate(AdminPatientRules::store(linkingExistingUser: $existing !== null), AdminPatientRules::storeMessages());

        $clinic = (bool) ($validated['is_clinic_patient'] ?? true);
        $private = (bool) ($validated['is_private_patient'] ?? false);

        if (! $clinic && ! $private) {
            throw ValidationException::withMessages(['is_clinic_patient' => PatientPracticeSettingGuard::requiredMessage()]);
        }

        $phones = app(PhoneE164Normalizer::class);
        $phone = $phones->format((string) ($validated['phone'] ?? ''));
        $therapistProfileId = EncryptedId::decode($validated['therapist_id']);

        if ($existing === null && $phone !== null && $phone !== '') {
            $duplicate = $phoneDuplicates->execute(new CheckPatientPhoneDuplicateData(
                phone: $phone,
                forDirectCreate: $request->boolean('direct_create'),
                audience: PatientPhoneDuplicateAudience::Admin,
                therapistUserId: (int) ($therapists->userIdForProfileId($therapistProfileId) ?? 0),
            ));

            if ($duplicate->blocked) {
                throw ValidationException::withMessages(['phone' => $duplicate->message]);
            }
        }

        try {
            $user = $action->execute(new AdminCreatePatientData(
                phone: $phone,
                firstName: NameCasing::format($validated['first_name']) ?? $validated['first_name'],
                lastName: NameCasing::format($validated['last_name']) ?? $validated['last_name'],
                middleName: isset($validated['middle_name']) ? NameCasing::format($validated['middle_name']) : null,
                dateOfBirth: $validated['date_of_birth'],
                gender: $validated['gender'],
                email: $validated['email'] ?? null,
                therapistProfileId: $therapistProfileId,
                existingUserId: $existing,
                guardianFirstName: $validated['guardian_first_name'] ?? null,
                guardianLastName: $validated['guardian_last_name'] ?? null,
                guardianPhone: $phones->format((string) ($validated['guardian_phone'] ?? '')),
                guardianRelationship: $validated['guardian_relationship'] ?? null,
                guardianConfirmed: $request->boolean('guardian_confirmed'),
                password: $validated['password'] ?? null,
                isClinicPatient: $clinic,
                isPrivatePatient: $private,
            ));
        } catch (PatientPracticeSettingRequiredException|PatientContactRequiredException|PatientLimitExceededException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        } catch (GuardianPhoneRefusedException $exception) {
            throw ValidationException::withMessages([
                $exception->confirmable ? 'guardian_confirmed' : 'guardian_phone' => $exception->getMessage(),
            ]);
        }

        $created = $this->records->latestRecordIdForUser((int) $user->id);
        abort_if($created === null, 500);

        return MutationResultResource::created($created);
    }

    public function show(string $patient, AdminPatientService $patients, PatientPortalService $portal): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('view', $record);

        return (new AdminPatientDetailResource(
            record: $record,
            user: $patients->find((int) $record->id),
            badge: $portal->resolvePortalAccessBadge((int) $record->id),
            activation: $portal->activationContext((int) $record->id),
            guardians: $patients->listGuardianLinks((int) $record->id),
        ))->response();
    }

    public function update(Request $request, string $patient, AdminPatientService $patients, AdminResetUserPasswordAction $passwords): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        $user = $patients->find((int) $record->id);
        $phones = app(PhoneE164Normalizer::class);
        $payload = $request->all();
        $payload['phone'] = $phones->format((string) ($payload['phone'] ?? '')) ?? '';

        $validated = $request->merge($payload)->validate(
            AdminPatientIdentityRules::api(),
            AdminPatientIdentityRules::apiMessages(),
        );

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
            $field = PatientUniqueConstraint::identityField($exception->getMessage());

            if ($field === null) {
                throw $exception;
            }

            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }

        $password = trim((string) ($validated['password'] ?? ''));

        if ($password !== '') {
            $passwords->execute($user, $password);
        }

        return MutationResultResource::of(['updated' => true, 'password_reset' => $password !== '']);
    }

    public function active(Request $request, string $patient, AdminPatientService $patients): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        $validated = $request->validate(AdminPatientRules::active());
        $patients->setActiveStatus((int) $record->id, (bool) $validated['is_active']);

        return MutationResultResource::of(['is_active' => (bool) $validated['is_active']]);
    }

    public function unlink(Request $request, string $patient, AdminPatientService $patients): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('unlink', $record);
        $request->validate(AdminPatientRules::unlink());

        try {
            $patients->unlinkPatientRelationship((int) $record->id, (int) auth()->id());
        } catch (PatientHasClinicalDataException|PatientHasClaimedAccountException $exception) {
            // A refusal lists every reason under `errors.reasons` (the blocked dialog), like the physio unlink.
            $reasons = $exception instanceof PatientHasClinicalDataException
                ? ($exception->counts?->toReasonItems() ?? [])
                : ['They have an active portal account'];

            throw ValidationException::withMessages([
                'confirm' => $exception->getMessage(),
                'reasons' => $reasons,
            ]);
        }

        return MutationResultResource::of(['unlinked' => true]);
    }

    public function deletion(string $patient, AdminPatientService $patients): JsonResponse
    {
        $record = $this->patient($patient, withTrashed: true);
        Gate::authorize('forceDelete', $record);

        return (new AdminPatientDeletionResource($patients->describeHardDeleteImpact((int) $record->id)))->response();
    }

    public function destroy(Request $request, string $patient, AdminPatientService $patients): JsonResponse
    {
        $record = $this->patient($patient, withTrashed: true);
        Gate::authorize('forceDelete', $record);
        $validated = $request->validate(AdminPatientRules::destroy());
        $summary = $patients->describeHardDeleteImpact((int) $record->id);

        if ($summary->isGuardianOfOthers() && ! ($validated['guardian_ack'] ?? false)) {
            throw ValidationException::withMessages(['guardian_ack' => 'Confirm that this person is a guardian of other patients.']);
        }

        $patients->hardDeletePatient((int) $record->id, (int) auth()->id());

        return MutationResultResource::deleted();
    }

    public function activation(Request $request, string $patient, PatientPortalService $portal, AdminPatientService $patients, UpdateGuardianContactAction $guardians): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        Gate::authorize('create', AccountActivationToken::class);
        $validated = $request->validate(AdminPatientRules::activation());

        if ($portal->activationTargetHasClaimedAccount((int) $record->id)) {
            throw ValidationException::withMessages(['phone' => self::ALREADY_LOGGED_IN]);
        }

        $phone = trim((string) $validated['phone']);
        $context = $portal->activationContext((int) $record->id);

        // A new number typed for a guardian-managed patient is saved on the guardian first, like the Filament page.
        if ($context->usesGuardianPhone && $phone !== trim($context->phone)) {
            $this->saveGuardianPhone($guardians, $patients, $record, $phone);
        }

        try {
            $sent = $portal->sendActivationLink((int) $record->id, $phone, (int) auth()->id());
        } catch (ActivationRateLimitException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        if (! $sent) {
            throw ValidationException::withMessages(['phone' => self::ALREADY_LOGGED_IN]);
        }

        return MutationResultResource::of(['sent' => true]);
    }

    /** A new booking code for the patient's account. The new code is in this answer only: never logged, never in the audit row. */
    public function regenerateBookingCode(string $patient, AccountBookingCodeService $codes, AuditLogService $audit): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        $user = $record->user;
        if ($user === null || ! $codes->isActivated($user)) {
            throw ValidationException::withMessages(['booking_code' => 'This patient has not activated their account yet.']);
        }

        $key = 'admin-booking-code:'.(int) $user->id;

        if (! RateLimiter::attempt($key, 5, static fn (): bool => true, 3600)) {
            abort(429, 'Too many new codes for this account. Try again in an hour.');
        }

        $plain = DB::transaction(function () use ($codes, $audit, $user): string {
            $plain = $codes->regenerate($user);
            $audit->log(
                action: AuditAction::PatientBookingCodeRegenerated,
                target: $user,
                actorId: (int) auth()->id(),
                actorType: AuditActorType::Admin,
            );

            return $plain;
        });

        return MutationResultResource::of(['booking_code' => $plain]);
    }

    public function updateGuardian(Request $request, string $patient, string $guardian, UpdateGuardianContactAction $action): JsonResponse
    {
        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        $phone = app(PhoneE164Normalizer::class)->format((string) $request->input('phone', '')) ?? '';
        $validated = $request->merge([
            'phone' => $phone,
            'relationship' => strtolower(trim((string) $request->input('relationship', ''))),
        ])->validate(AdminPatientRules::guardian(), AdminPatientRules::guardianMessages());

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

        return MutationResultResource::updated();
    }

    public function destroyGuardian(string $patient, string $guardian, RemoveGuardianRelationshipAction $action): JsonResponse
    {
        abort_unless(GuardianPatient::query()->where('patient_id', EncryptedId::decode($patient))->whereKey(EncryptedId::decode($guardian))->exists(), 404);

        $record = $this->patient($patient);
        Gate::authorize('update', $record);
        $action->execute(new RemoveGuardianRelationshipData(
            guardianPatientId: EncryptedId::decode($guardian),
            actorUserId: (int) auth()->id(),
        ));

        return MutationResultResource::of(['removed' => true]);
    }

    private function saveGuardianPhone(UpdateGuardianContactAction $guardians, AdminPatientService $patients, Patient $record, string $phone): void
    {
        $link = $patients->listGuardianLinks((int) $record->id)
            ->filter(static fn ($candidate): bool => ! $candidate->isRevoked())
            ->sortBy('created_at')
            ->first();
        $guardian = $link?->guardianUser;

        if ($link === null || $guardian === null) {
            return;
        }

        try {
            $guardians->execute(new AdminUpdateGuardianContactData(
                guardianPatientId: (int) $link->id,
                firstName: (string) $guardian->first_name,
                lastName: (string) $guardian->last_name,
                phone: $phone,
                relationship: (string) $link->relationship,
            ), (int) $record->id, (int) auth()->id());
        } catch (RuntimeException $exception) {
            // Only the repository's curated plain RuntimeException ("already used by another account") is user-facing;
            // query, model-not-found and other subclasses may carry SQL or internals, so they propagate.
            if ($exception::class !== RuntimeException::class) {
                throw $exception;
            }

            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }
    }

    private function patient(string $encrypted, bool $withTrashed = false): Patient
    {
        $record = $this->records->findRecord(EncryptedId::decode($encrypted), $withTrashed);
        abort_if($record === null, 404);

        return $record;
    }
}
