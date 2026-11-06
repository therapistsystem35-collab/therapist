<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Patient\CheckPatientPhoneDuplicateAction;
use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\Actions\Patient\PinPatientAction;
use App\Domains\Patients\Actions\Patient\ReorderPinnedPatientsAction;
use App\Domains\Patients\Actions\Patient\UnpinPatientAction;
use App\Domains\Patients\DTO\Patient\CheckPatientPhoneDuplicateData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\DTO\Patient\PinPatientData;
use App\Domains\Patients\DTO\Patient\ReorderPinnedPatientsData;
use App\Domains\Patients\DTO\Patient\UnpinPatientData;
use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;
use App\Domains\Patients\Exceptions\InvalidPinnedPatientOrderException;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPinLimitExceededException;
use App\Domains\Patients\Exceptions\PatientPracticeSettingRequiredException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Requests\ReorderPinnedPatientsRules;
use App\Domains\Patients\Requests\SearchPhysioPatientsRules;
use App\Domains\Patients\Requests\StorePhysioPatientRules;
use App\Domains\Patients\Services\PatientSearchService;
use App\Domains\Patients\Services\PhysioPatientListService;
use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\Patients\PatientSearchResultResource;
use App\Http\Resources\Physio\Patients\PhysioPatientListResource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Physio patients list and the add-patient modal (F7).
 * Filter names stay q / case / account / practice. Form fields stay addForm_*.
 * Create and link answer `{data: {id, message}}` (201); a full caseload is a 422 with a message.
 */
final class PhysioPatientsController
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly PhysioPatientListService $lists,
        private readonly PatientRepository $patients,
        private readonly PatientSearchService $search,
        private readonly CreatePatientAction $createPatient,
        private readonly CheckPatientPhoneDuplicateAction $phoneDuplicates,
        private readonly PinPatientAction $pin,
        private readonly UnpinPatientAction $unpin,
        private readonly ReorderPinnedPatientsAction $reorder,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = PhysioRecords::therapist();
        Gate::authorize('viewAny', Patient::class);

        $filters = $this->filters($request);
        $cursor = $this->cursor($request->query('cursor'));
        $page = $this->lists->listForTherapist((int) $user->id, $filters, self::PER_PAGE, $cursor);

        return (new PhysioPatientListResource($page, $this->lists->summaryForTherapist((int) $user->id), $filters->isDefault()))
            ->additional(['meta' => PhysioPatientListResource::meta($page, $this->lists->countForTherapist((int) $user->id, $filters))])
            ->response();
    }

    public function searchPatients(Request $request): JsonResponse
    {
        $user = PhysioRecords::therapist();
        Gate::authorize('viewAny', Patient::class);

        $validated = $request->validate(SearchPhysioPatientsRules::rules(), SearchPhysioPatientsRules::messages());
        SearchPhysioPatientsRules::assertSearchable($validated);

        return (new PatientSearchResultResource($this->search->search([
            'phone' => (string) ($validated['addForm_phone'] ?? ''),
            'firstName' => (string) ($validated['addForm_firstName'] ?? ''),
            'lastName' => (string) ($validated['addForm_lastName'] ?? ''),
            'dob' => (string) ($validated['addForm_dob'] ?? ''),
            'email' => (string) ($validated['addForm_email'] ?? ''),
        ], (int) $user->id)))->response();
    }

    public function store(Request $request): JsonResponse
    {
        $user = PhysioRecords::therapist();
        Gate::authorize('create', Patient::class);

        return $this->created($request, $user, linkingUserId: null, direct: true);
    }

    public function link(Request $request): JsonResponse
    {
        $user = PhysioRecords::therapist();
        Gate::authorize('link', Patient::class);

        $encrypted = (string) $request->input('encrypted_user_id', '');
        $existing = $this->search->findUserById(EncryptedId::decode($encrypted));
        if (! $existing instanceof User) {
            throw (new ModelNotFoundException)->setModel(User::class);
        }

        $clinic = $request->boolean('addForm_isClinicPatient');
        $private = $request->boolean('addForm_isPrivatePatient');
        if (! PatientPracticeSettingGuard::hasAny($clinic, $private)) {
            throw ValidationException::withMessages(['addForm_isClinicPatient' => PatientPracticeSettingGuard::requiredMessage()]);
        }

        try {
            $patient = $this->createPatient->execute(new CreatePatientData(
                therapistUserId: (int) $user->id,
                firstName: (string) ($existing->first_name ?? 'Existing'),
                middleName: $existing->middle_name !== null ? (string) $existing->middle_name : null,
                lastName: (string) ($existing->last_name ?? 'User'),
                dateOfBirth: $existing->date_of_birth?->format('Y-m-d') ?? '1990-01-01',
                gender: (string) ($existing->gender ?? 'male'),
                phone: (string) ($existing->phone ?? $request->input('addForm_phone', '')),
                email: $existing->email !== null ? (string) $existing->email : null,
                isClinicPatient: $clinic,
                isPrivatePatient: $private,
            ), (int) $user->id, (int) $existing->id);
        } catch (PatientPracticeSettingRequiredException $exception) {
            throw ValidationException::withMessages(['addForm_isClinicPatient' => $exception->getMessage()]);
        } catch (PatientLimitExceededException $exception) {
            abort(422, $exception->getMessage());
        }

        return MutationResultResource::of([
            'id' => EncryptedId::encode((int) $patient->id),
            'message' => 'Patient added to your list',
        ], 201);
    }

    public function togglePin(Request $request, string $patient): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $record = $this->owned($patient, (int) $user->id);
        Gate::authorize('update', $record);

        try {
            if ((bool) $record->is_pinned) {
                $this->unpin->execute(new UnpinPatientData(
                    patientId: (int) $record->id,
                    therapistUserId: (int) $user->id,
                ));
            } else {
                $this->pin->execute(new PinPatientData(
                    patientId: (int) $record->id,
                    therapistUserId: (int) $user->id,
                ));
            }
        } catch (PatientPinLimitExceededException $exception) {
            abort(422, $exception->getMessage());
        }

        return MutationResultResource::of(['pinned' => ! (bool) $record->is_pinned]);
    }

    public function reorderPins(Request $request): JsonResponse
    {
        $user = PhysioRecords::therapist();
        $encoded = $request->validate(ReorderPinnedPatientsRules::rules())['ids'];

        try {
            $ordered = [];
            foreach ($encoded as $id) {
                $record = $this->owned((string) $id, (int) $user->id);
                Gate::authorize('update', $record);
                $ordered[] = (int) $record->id;
            }
            $this->reorder->execute(new ReorderPinnedPatientsData(
                therapistUserId: (int) $user->id,
                orderedPatientIds: $ordered,
            ));
        } catch (InvalidPinnedPatientOrderException $exception) {
            abort(422, $exception->getMessage());
        } catch (AuthorizationException|HttpException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            abort(422, 'Could not save pinned order. Refreshing the list.');
        }

        return MutationResultResource::of(['saved' => true]);
    }

    private function created(Request $request, User $user, ?int $linkingUserId, bool $direct): JsonResponse
    {
        $hasGuardian = $request->boolean('addForm_hasGuardian');
        $validated = $request->validate(
            StorePhysioPatientRules::rules(
                linkingExistingUser: false,
                requireDobGender: false,
                phoneRequired: ! $hasGuardian,
                withGuardian: $hasGuardian,
                withPracticeFlags: true,
                requirePracticeSelection: false,
            ),
            StorePhysioPatientRules::messages(),
        );

        $phone = trim((string) ($validated['addForm_phone'] ?? ''));
        if ($phone !== '') {
            $duplicate = $this->phoneDuplicates->execute(new CheckPatientPhoneDuplicateData(
                phone: $phone,
                forDirectCreate: $direct,
                audience: PatientPhoneDuplicateAudience::Physio,
                therapistUserId: (int) $user->id,
            ));
            if ($duplicate->blocked) {
                throw ValidationException::withMessages([$duplicate->errorField => $duplicate->message]);
            }
        }

        $clinic = (bool) ($validated['addForm_isClinicPatient'] ?? false);
        $private = (bool) ($validated['addForm_isPrivatePatient'] ?? false);
        if (! $clinic && ! $private) {
            $clinic = true;
        }

        try {
            $patient = $this->createPatient->execute(new CreatePatientData(
                therapistUserId: (int) $user->id,
                firstName: trim((string) $validated['addForm_firstName']),
                middleName: $this->blank($validated['addForm_middleName'] ?? null),
                lastName: trim((string) $validated['addForm_lastName']),
                dateOfBirth: trim((string) ($validated['addForm_dob'] ?? '')),
                gender: trim((string) ($validated['addForm_gender'] ?? '')),
                phone: $phone !== '' ? $phone : null,
                email: $this->blank($validated['addForm_email'] ?? null),
                guardianFirstName: $hasGuardian ? $this->blank($validated['addForm_guardianFirstName'] ?? null) : null,
                guardianLastName: $hasGuardian ? $this->blank($validated['addForm_guardianLastName'] ?? null) : null,
                guardianPhone: $hasGuardian ? $this->blank($validated['addForm_guardianPhone'] ?? null) : null,
                guardianRelationship: $hasGuardian ? $this->blank($validated['addForm_guardianRelationship'] ?? null) : null,
                isClinicPatient: $clinic,
                isPrivatePatient: $private,
            ), (int) $user->id, $linkingUserId);
        } catch (PatientPracticeSettingRequiredException $exception) {
            throw ValidationException::withMessages(['addForm_isClinicPatient' => $exception->getMessage()]);
        } catch (PatientContactRequiredException) {
            throw ValidationException::withMessages([
                'addForm_phone' => 'Add the patient\'s phone number, or check Guardian and fill in their contact details.',
            ]);
        } catch (PatientLimitExceededException $exception) {
            abort(422, $exception->getMessage());
        } catch (RuntimeException $exception) {
            throw match ($exception->getMessage()) {
                'This email address is already registered.' => ValidationException::withMessages(['addForm_email' => $exception->getMessage()]),
                'This phone number is already registered.' => ValidationException::withMessages(['addForm_phone' => $exception->getMessage()]),
                default => $exception,
            };
        }

        return MutationResultResource::of([
            'id' => EncryptedId::encode((int) $patient->id),
            'message' => 'Patient created',
        ], 201);
    }

    private function filters(Request $request): PhysioPatientListFilterData
    {
        $search = trim((string) $request->query('q', ''));
        if ($search === '' || $search === '*' || strlen($search) < 2) {
            $search = null;
        }

        $case = (string) $request->query('case', 'all');
        $account = (string) $request->query('account', 'all');
        $practice = (string) $request->query('practice', 'all');

        return new PhysioPatientListFilterData(
            search: $search,
            caseStatusFilter: in_array($case, ['open', 'closed'], true) ? $case : null,
            accountStatusFilter: in_array($account, ['active', 'not_activated'], true) ? $account : null,
            practiceTypeFilter: in_array($practice, ['clinic', 'private', 'both'], true) ? $practice : null,
        );
    }

    private function cursor(mixed $encoded): ?Cursor
    {
        if (! is_string($encoded) || $encoded === '') {
            return null;
        }

        try {
            return Cursor::fromEncoded($encoded);
        } catch (Throwable) {
            abort(422, 'That page link is no longer valid.');
        }
    }

    private function owned(string $encrypted, int $therapistId): Patient
    {
        $patient = $this->patients->findForTherapist(EncryptedId::decode($encrypted), $therapistId);
        if ($patient === null) {
            throw (new ModelNotFoundException)->setModel(Patient::class);
        }

        return $patient;
    }

    private function blank(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
