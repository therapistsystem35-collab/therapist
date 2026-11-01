<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Support\TherapistPortalStatusResolver;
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
use App\Domains\Patients\Requests\StorePhysioPatientRules;
use App\Domains\Patients\Services\PatientSearchService;
use App\Domains\Patients\Services\PhysioPatientListService;
use App\Domains\Patients\Support\PatientPinOrder;
use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Physio patients list and the add-patient modal (F7).
 * Filter names stay q / case / account / practice. Form fields stay addForm_*.
 */
final class PhysioPatientsController
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly PhysioPatientListService $lists,
        private readonly TherapistPortalStatusResolver $portalStatus,
        private readonly PhoneDisplayFormatter $phones,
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
        $user = $this->therapist($request);
        Gate::authorize('viewAny', Patient::class);

        $filters = $this->filters($request);
        $cursor = $this->cursor($request->query('cursor'));
        $page = $this->lists->listForTherapist((int) $user->id, $filters, self::PER_PAGE, $cursor);

        $rows = [];
        foreach ($page->items() as $patient) {
            if ($patient instanceof Patient) {
                $rows[] = $this->row($patient);
            }
        }

        return response()->json([
            'data' => $rows,
            'meta' => [
                'per_page' => self::PER_PAGE,
                'total' => $this->lists->countForTherapist((int) $user->id, $filters),
                'next_cursor' => $page->nextCursor()?->encode(),
                'prev_cursor' => $page->previousCursor()?->encode(),
                'has_more' => $page->hasMorePages(),
                'has_prev' => $page->previousCursor() !== null,
            ],
            'stats' => [
                'caseload' => $this->lists->countCaseloadForTherapist((int) $user->id),
                'open_cases' => $this->lists->countOpenCasesForTherapist((int) $user->id),
                'closed_cases' => $this->lists->countClosedCasesForTherapist((int) $user->id),
                'pinned_count' => PatientPinOrder::countForTherapist((int) $user->id),
                'pin_limit' => PatientPinOrder::MAX_PINNED,
            ],
            'pin_sort' => $filters->isDefault(),
            'phone_countries' => PhoneCountryHelper::options(),
        ]);
    }

    public function searchPatients(Request $request): JsonResponse
    {
        $user = $this->therapist($request);
        Gate::authorize('viewAny', Patient::class);

        $validated = $request->validate([
            'addForm_phone' => ['nullable', 'string', 'min:4'],
            'addForm_firstName' => ['nullable', 'string', 'max:100'],
            'addForm_lastName' => ['nullable', 'string', 'max:100'],
            'addForm_dob' => ['nullable', 'string'],
            'addForm_email' => ['nullable', 'string'],
            'addForm_isClinicPatient' => ['boolean'],
            'addForm_isPrivatePatient' => ['boolean'],
        ], [
            'addForm_phone.min' => 'Enter at least 4 digits of phone number to search.',
            'addForm_firstName.max' => 'First name must not exceed 100 characters.',
            'addForm_lastName.max' => 'Last name must not exceed 100 characters.',
        ]);

        $clinic = (bool) ($validated['addForm_isClinicPatient'] ?? false);
        $private = (bool) ($validated['addForm_isPrivatePatient'] ?? false);
        if (! PatientPracticeSettingGuard::hasAny($clinic, $private)) {
            return response()->json([
                'message' => PatientPracticeSettingGuard::requiredMessage(),
                'errors' => ['addForm_isClinicPatient' => [PatientPracticeSettingGuard::requiredMessage()]],
            ], 422);
        }

        $phone = (string) ($validated['addForm_phone'] ?? '');
        $phoneDigits = strlen((string) preg_replace('/\D+/', '', $phone));
        $phoneAlone = $phone !== '' && $phoneDigits >= 4;
        if (! $phoneAlone) {
            $filled = collect([
                trim((string) ($validated['addForm_firstName'] ?? '')) !== '',
                trim((string) ($validated['addForm_lastName'] ?? '')) !== '',
                trim((string) ($validated['addForm_dob'] ?? '')) !== '',
                trim((string) ($validated['addForm_email'] ?? '')) !== '',
            ])->filter()->count();
            $total = ($phoneDigits >= 4 ? 1 : 0) + $filled;
            if ($total < 2) {
                $message = 'Enter a phone number, or fill in at least 2 other fields (name, date of birth, or email) to search.';

                return response()->json([
                    'message' => $message,
                    'errors' => ['addForm_phone' => [$message]],
                ], 422);
            }
        }

        return response()->json($this->search->search([
            'phone' => $phone,
            'firstName' => (string) ($validated['addForm_firstName'] ?? ''),
            'lastName' => (string) ($validated['addForm_lastName'] ?? ''),
            'dob' => (string) ($validated['addForm_dob'] ?? ''),
            'email' => (string) ($validated['addForm_email'] ?? ''),
        ], (int) $user->id));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->therapist($request);
        Gate::authorize('create', Patient::class);

        return $this->created($request, $user, linkingUserId: null, direct: true);
    }

    public function link(Request $request): JsonResponse
    {
        $user = $this->therapist($request);
        Gate::authorize('link', Patient::class);

        $encrypted = (string) $request->input('encrypted_user_id', '');
        $existing = $this->search->findUserById(EncryptedId::decode($encrypted));
        if (! $existing instanceof User) {
            throw (new ModelNotFoundException)->setModel(User::class);
        }

        $clinic = $request->boolean('addForm_isClinicPatient');
        $private = $request->boolean('addForm_isPrivatePatient');
        if (! PatientPracticeSettingGuard::hasAny($clinic, $private)) {
            return response()->json([
                'message' => PatientPracticeSettingGuard::requiredMessage(),
                'errors' => ['addForm_isClinicPatient' => [PatientPracticeSettingGuard::requiredMessage()]],
            ], 422);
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
            return $this->fieldError('addForm_isClinicPatient', $exception->getMessage());
        } catch (PatientLimitExceededException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $patient->id),
                'message' => 'Patient added to your list',
            ],
        ], 201);
    }

    public function togglePin(Request $request, string $patient): JsonResponse
    {
        $user = $this->therapist($request);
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
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => ['pinned' => ! (bool) $record->is_pinned]]);
    }

    public function reorderPins(Request $request): JsonResponse
    {
        $user = $this->therapist($request);
        $encoded = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'string'],
        ])['ids'];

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
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (AuthorizationException|HttpException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Could not save pinned order. Refreshing the list.'], 422);
        }

        return response()->json(['data' => ['saved' => true]]);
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
                return $this->fieldError($duplicate->errorField, $duplicate->message);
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
            return $this->fieldError('addForm_isClinicPatient', $exception->getMessage());
        } catch (PatientContactRequiredException) {
            return $this->fieldError(
                'addForm_phone',
                'Add the patient\'s phone number, or check Guardian and fill in their contact details.',
            );
        } catch (PatientLimitExceededException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (RuntimeException $exception) {
            return match ($exception->getMessage()) {
                'This email address is already registered.' => $this->fieldError('addForm_email', $exception->getMessage()),
                'This phone number is already registered.' => $this->fieldError('addForm_phone', $exception->getMessage()),
                default => throw $exception,
            };
        }

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $patient->id),
                'message' => 'Patient created',
            ],
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Patient $patient): array
    {
        $account = $patient->user;
        $parts = array_filter([
            $account?->first_name,
            ($account?->middle_name !== null && trim((string) $account->middle_name) !== '') ? $account->middle_name : null,
            $account?->last_name,
        ], static fn (mixed $part): bool => is_string($part) && trim($part) !== '');
        $name = trim(implode(' ', $parts));
        $first = trim((string) ($account?->first_name ?? ''));
        $last = trim((string) ($account?->last_name ?? ''));
        $initials = mb_strtoupper(mb_substr($first, 0, 1)).mb_strtoupper(mb_substr($last, 0, 1));
        $status = $account !== null
            ? $this->portalStatus->resolveForPatientUser($account)
            : \App\Domains\PatientPortal\Enums\TherapistPortalStatus::NotActivated;
        $email = trim((string) ($account?->email ?? ''));

        return [
            'id' => EncryptedId::encode((int) $patient->id),
            'name' => $name,
            'initials' => $initials !== '' ? $initials : '?',
            'phone' => $this->phones->format($account?->phone),
            'email' => $email !== '' ? $email : null,
            'portal_label' => $status->label(),
            'portal_variant' => $status->badgeVariant(),
            'has_open_case' => (bool) ($patient->has_open_case ?? false),
            'is_pinned' => (bool) $patient->is_pinned,
        ];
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

    private function therapist(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        return $user;
    }

    private function blank(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    private function fieldError(string $field, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'errors' => [$field => [$message]],
        ], 422);
    }
}
