<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Core\Support\Exceptions\DuplicatePaymentMutationException;
use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Finance\Actions\RecordSessionPaymentAction;
use App\Domains\Finance\DTO\RecordSessionPaymentData;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Requests\SessionFormRules;
use App\Domains\Sessions\Services\SessionExerciseService;
use App\Domains\Sessions\Services\SessionService;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Session panel on the physio case page (F19). The /patients/session URL redirects here.
 * Field names stay sessionForm_*, sessionEdit_*, exerciseForm_*, and paymentForm.*.
 */
final class PhysioCaseSessionController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly InjuryService $injuries,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly SessionService $sessions,
        private readonly SessionExerciseService $exercises,
        private readonly FormEntryService $entries,
        private readonly TemplateService $templates,
        private readonly TransactionService $transactions,
        private readonly RecordSessionPaymentAction $payments,
    ) {}

    public function show(string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->case($patient, $case);
        $row = $this->session($record, $session);

        return response()->json($this->payload($record, $row));
    }

    public function store(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->open($patient, $case, 'Cannot add sessions to a closed case.');
        Gate::authorize('create', WorkoutSession::class);
        if ($request->input('sessionForm_duration') === 0 || $request->input('sessionForm_duration') === '0') {
            $request->merge(['sessionForm_duration' => null]);
        }
        $validated = $request->validate(array_merge(
            ['sessionForm_date' => SessionFormRules::sessionDateRules($record)],
            SessionFormRules::sharedSessionFieldRules('sessionForm'),
        ), SessionFormRules::sharedSessionFieldMessages('sessionForm'));

        $session = $this->sessions->createForCase(new CreateSessionData(
            injuryId: (int) $record->id,
            therapistId: (int) auth()->id(),
            sessionDate: (string) $validated['sessionForm_date'],
            durationMinutes: $this->intOrNull($validated['sessionForm_duration'] ?? null),
            painLevelBefore: $this->intOrNull($validated['sessionForm_pain_before'] ?? null),
            painLevelAfter: $this->intOrNull($validated['sessionForm_pain_after'] ?? null),
            progressionEvaluation: $this->blank($validated['sessionForm_progression'] ?? null),
            notes: $this->blank($validated['sessionForm_notes'] ?? null),
            feedback: $this->blank($validated['sessionForm_feedback'] ?? null),
        ));

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $session->id),
                'message' => 'Session added successfully.',
            ],
        ], 201);
    }

    public function update(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $row = $this->session($record, $session, update: true);
        if ($request->input('sessionEdit_duration') === 0 || $request->input('sessionEdit_duration') === '0') {
            $request->merge(['sessionEdit_duration' => null]);
        }
        $validated = $request->validate(array_merge(
            ['sessionEdit_date' => SessionFormRules::sessionDateRules($record)],
            SessionFormRules::sharedSessionFieldRules(
                'sessionEdit',
                withTreatment: true,
                currentProgression: $this->blank($request->input('sessionEdit_progression')),
            ),
        ), SessionFormRules::sharedSessionFieldMessages('sessionEdit'));

        $saved = $this->sessions->updateSession($row, new UpdateSessionData(
            sessionDate: (string) $validated['sessionEdit_date'],
            durationMinutes: $this->intOrNull($validated['sessionEdit_duration'] ?? null),
            painLevelBefore: $this->intOrNull($validated['sessionEdit_pain_before'] ?? null),
            painLevelAfter: $this->intOrNull($validated['sessionEdit_pain_after'] ?? null),
            progressionEvaluation: $this->blank($validated['sessionEdit_progression'] ?? null),
            notes: $this->blank($validated['sessionEdit_notes'] ?? null),
            feedback: $this->blank($validated['sessionEdit_feedback'] ?? null),
            treatment: $this->blank($validated['sessionEdit_treatment'] ?? null),
        ));

        return response()->json([
            'data' => ['message' => 'Session updated successfully.'],
            'session' => $this->payload($record, $saved),
        ]);
    }

    public function destroy(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $row = $this->session($record, $session, update: true);
        if ((string) $request->input('confirm') !== 'DELETE') {
            return response()->json([
                'message' => 'Type DELETE to confirm.',
                'errors' => ['confirm' => ['Type DELETE to confirm.']],
            ], 422);
        }
        $this->guard->authorizeSessionBelongsToCase((int) $row->id, (int) $record->id);
        Gate::authorize('delete', $row);
        $this->sessions->deleteSession($row);

        return response()->json(['data' => ['message' => 'Session deleted successfully.']]);
    }

    public function saveTreatment(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $row = $this->session($record, $session, update: true);
        $validated = $request->validate([
            'sessionTreatmentDraft' => SessionFormRules::treatmentRule(),
        ]);
        $saved = $this->sessions->updateSession($row, new UpdateSessionData(
            sessionDate: $row->session_date->format('Y-m-d'),
            durationMinutes: $row->duration_minutes,
            painLevelBefore: $row->pain_level_before,
            painLevelAfter: $row->pain_level_after,
            progressionEvaluation: $row->progression_evaluation,
            notes: $row->notes,
            feedback: $row->feedback,
            treatment: $this->blank($validated['sessionTreatmentDraft'] ?? null),
        ));

        return response()->json([
            'data' => ['message' => 'Treatment notes saved.'],
            'session' => $this->payload($record, $saved),
        ]);
    }

    public function storeExercise(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $row = $this->session($record, $session, update: true);
        $rules = SessionFormRules::exerciseFormRules('exerciseForm');
        $rules['exerciseForm_exercise_id'] = ['required', 'string'];
        $validated = $request->validate($rules, SessionFormRules::exerciseFormMessages('exerciseForm'));
        $exerciseId = $this->exerciseId((string) $validated['exerciseForm_exercise_id']);

        try {
            $this->exercises->add(new AddExerciseToSessionData(
                sessionId: (int) $row->id,
                exerciseId: $exerciseId,
                sets: $this->intOrNull($validated['exerciseForm_sets'] ?? null),
                reps: $this->intOrNull($validated['exerciseForm_reps'] ?? null),
                weight: isset($validated['exerciseForm_weight']) ? (float) $validated['exerciseForm_weight'] : null,
                durationSeconds: $this->intOrNull($validated['exerciseForm_duration_seconds'] ?? null),
                equipment: $this->blank($validated['exerciseForm_equipment'] ?? null),
                notes: $this->blank($validated['exerciseForm_notes'] ?? null),
                timesPerDay: $this->intOrNull($validated['exerciseForm_times_per_day'] ?? null),
                daysPerWeek: $this->intOrNull($validated['exerciseForm_days_per_week'] ?? null),
                side: $this->blank($validated['exerciseForm_side'] ?? null),
            ));
        } catch (InvalidSessionExerciseException $exception) {
            throw ValidationException::withMessages([
                'exerciseForm_exercise_id' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'data' => ['message' => 'Exercise added.'],
            'session' => $this->payload($record, $row->fresh() ?? $row),
        ], 201);
    }

    public function storePayment(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $row = $this->session($record, $session, update: true);
        Gate::authorize('create', Transaction::class);
        $owner = $record->patient;
        abort_if($owner === null, 404);
        $validated = $request->validate([
            'paymentForm.amount' => ['required', 'numeric', 'min:0.01'],
            'paymentForm.transactionDate' => ['required', 'date'],
        ], [
            'paymentForm.amount.required' => 'Amount is required.',
            'paymentForm.amount.min' => 'Amount must be greater than zero.',
            'paymentForm.transactionDate.required' => 'Payment date is required.',
        ]);
        $storageAmount = round((float) CurrencyHelper::normalizeAmountInput((string) $validated['paymentForm']['amount']), 2);
        if ($storageAmount < 0.01) {
            throw ValidationException::withMessages([
                'paymentForm.amount' => 'Amount must be greater than zero.',
            ]);
        }

        try {
            $this->payments->execute(new RecordSessionPaymentData(
                patientId: (int) $owner->id,
                patientName: $owner->fullName() ?? '',
                sessionDate: $row->session_date->format('Y-m-d'),
                amount: $storageAmount,
                transactionDate: (string) $validated['paymentForm']['transactionDate'],
                therapistId: (int) auth()->id(),
            ));
        } catch (DuplicatePaymentMutationException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'data' => ['message' => 'Payment recorded successfully.'],
            'session' => $this->payload($record, $row),
        ], 201);
    }

    public function assignTemplate(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->open($patient, $case, 'This case is closed. Reopen the case to make changes.');
        $row = $this->session($record, $session, update: true);
        $validated = $request->validate([
            'template_id' => ['required', 'string'],
        ]);
        $template = $this->templates->findVisibleToTherapist(
            EncryptedId::decode($validated['template_id']),
            (int) auth()->id(),
        );
        abort_if($template === null, 404);

        try {
            $this->entries->assignToSession(new AssignTemplateToSessionData(
                templateId: (int) $template->id,
                sessionId: (int) $row->id,
                therapistUserId: (int) auth()->id(),
            ));
        } catch (TemplateCannotBeAssignedException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'data' => ['message' => 'Template assigned.'],
            'session' => $this->payload($record, $row),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Injury $case, WorkoutSession $session): array
    {
        $owner = $case->patient;
        $summary = $owner === null
            ? ['total' => 0.0, 'count' => 0]
            : $this->transactions->sumSessionPayments(
                (int) auth()->id(),
                (int) $owner->id,
                $session->session_date->format('Y-m-d'),
            );
        $log = $this->exercises->listForSession((int) $session->id);

        return [
            'id' => EncryptedId::encode((int) $session->id),
            'date' => $session->session_date->format('Y-m-d'),
            'date_label' => $session->session_date->format('M d, Y'),
            'duration' => $session->duration_minutes,
            'pain_before' => $session->pain_level_before,
            'pain_after' => $session->pain_level_after,
            'progression' => $session->progression_evaluation,
            'notes' => $session->notes,
            'feedback' => $session->feedback,
            'treatment' => $session->treatment,
            'closed' => $this->guard->isCaseClosed($case),
            'exercises_without_dose' => $log->reject(static fn (SessionExercise $row): bool => ExportExerciseProgramAction::hasDose($row))->count(),
            'exercises' => $log->map(static fn ($row): array => [
                'id' => EncryptedId::encode((int) $row->id),
                'name' => (string) ($row->exercise?->name ?? 'Exercise'),
                'sets' => $row->sets,
                'reps' => $row->reps,
                'notes' => $row->notes,
            ])->values()->all(),
            'templates' => $this->entries->listForSession((int) $session->id)
                ->map(static fn (FormEntry $entry): array => [
                    'id' => EncryptedId::encode((int) $entry->id),
                    'name' => (string) ($entry->template?->name ?? 'Template'),
                    'filled' => $entry->filled_at !== null,
                ])->values()->all(),
            'payment' => [
                'total' => CurrencyHelper::symbol('USD').number_format((float) $summary['total'], 2, '.', ','),
                'count' => (int) $summary['count'],
            ],
        ];
    }

    private function open(string $patient, string $case, string $message): Injury
    {
        $record = $this->case($patient, $case, update: true);
        try {
            $this->guard->assertCaseOpen($record, $message);
        } catch (InvalidCaseStateException $exception) {
            throw ValidationException::withMessages(['case' => $exception->getMessage()]);
        }

        return $record;
    }

    private function case(string $patient, string $case, bool $update = false): Injury
    {
        $patientId = EncryptedId::decode($patient);
        $caseId = EncryptedId::decode($case);
        $therapistId = (int) auth()->id();
        $this->guard->authorizePatientOwnership($patientId, $therapistId);

        $record = $this->patients->findForTherapist($patientId, $therapistId);
        abort_if($record === null, 404);
        $record->loadMissing('user');
        abort_unless(auth()->user()?->can($update ? 'update' : 'view', $record) ?? false, 403);
        $this->guard->authorizeCaseOwnership($caseId, (int) $record->user_id, $therapistId);

        $injury = $this->injuries->findForPatient($caseId, (int) $record->user_id);
        abort_if($injury === null, 404);
        abort_unless((int) $injury->therapist_id === $therapistId, 403);
        abort_unless(auth()->user()?->can($update ? 'update' : 'view', $injury) ?? false, 403);
        $injury->setRelation('patient', $record);

        return $injury;
    }

    private function session(Injury $case, string $encrypted, bool $update = false): WorkoutSession
    {
        $session = $this->sessions->findById(EncryptedId::decode($encrypted));
        abort_if($session === null || (int) $session->injury_id !== (int) $case->id, 404);
        abort_unless(auth()->user()?->can($update ? 'update' : 'view', $session) ?? false, 403);

        return $session;
    }

    private function exerciseId(string $value): int
    {
        $id = ctype_digit($value) ? (int) $value : EncryptedId::decode($value);
        if (! Exercise::query()->whereKey($id)->exists()) {
            throw ValidationException::withMessages([
                'exerciseForm_exercise_id' => 'The selected exercise is invalid.',
            ]);
        }

        return $id;
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function blank(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
