<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\BlankToNull;
use App\Core\Support\EncryptedId;
use App\Core\Support\Exceptions\DuplicatePaymentMutationException;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Finance\Actions\RecordSessionPaymentAction;
use App\Domains\Finance\DTO\RecordSessionPaymentData;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Finance\Support\CurrencyHelper;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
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
use App\Domains\Templates\Requests\AssignTemplateRules;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\Cases\CaseSessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Session panel on the physio case page (F19). The /patients/session URL redirects here.
 * Field names stay sessionForm_*, sessionEdit_*, exerciseForm_*, and paymentForm.*.
 * Writes answer `{data: {id}}` (new session) or `{data: {updated: true}}`; the page refetches.
 */
final class PhysioCaseSessionController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly SessionService $sessions,
        private readonly SessionExerciseService $exercises,
        private readonly ExerciseRepository $exerciseLibrary,
        private readonly FormEntryService $entries,
        private readonly TemplateService $templates,
        private readonly TransactionService $transactions,
        private readonly RecordSessionPaymentAction $payments,
    ) {}

    public function show(string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->records->case($patient, $case);
        $row = $this->records->session($record, $session);
        $owner = $record->patient;
        $profile = auth()->user()?->therapistProfile;

        return (new CaseSessionResource(
            $row,
            closed: $this->guard->isCaseClosed($record),
            exercises: $this->exercises->listForSession((int) $row->id),
            templates: $this->entries->listForSession((int) $row->id),
            payments: $owner === null
                ? ['total' => 0.0, 'count' => 0]
                : $this->transactions->sumSessionPayments((int) auth()->id(), (int) $owner->id, $row->session_date->format('Y-m-d')),
            currency: (string) ($profile?->currency ?? 'USD'),
            lbpRate: (float) ($profile?->lbp_rate ?? 90000.0),
            caseOrdinal: $this->sessions->caseOrdinal($row),
            assignableTemplates: $this->templates->listAssignableToTherapist((int) auth()->id(), forCase: false),
        ))->response();
    }

    public function store(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case, 'Cannot add sessions to a closed case.');
        Gate::authorize('create', WorkoutSession::class);
        $this->zeroDurationToNull($request, 'sessionForm_duration');
        $validated = $request->validate(
            SessionFormRules::caseSessionStoreRules($record),
            SessionFormRules::sharedSessionFieldMessages('sessionForm'),
        );

        $session = $this->sessions->createForCase(new CreateSessionData(
            injuryId: (int) $record->id,
            therapistId: (int) auth()->id(),
            sessionDate: (string) $validated['sessionForm_date'],
            durationMinutes: BlankToNull::int($validated['sessionForm_duration'] ?? null),
            painLevelBefore: BlankToNull::int($validated['sessionForm_pain_before'] ?? null),
            painLevelAfter: BlankToNull::int($validated['sessionForm_pain_after'] ?? null),
            progressionEvaluation: BlankToNull::string($validated['sessionForm_progression'] ?? null),
            notes: BlankToNull::string($validated['sessionForm_notes'] ?? null),
            feedback: BlankToNull::string($validated['sessionForm_feedback'] ?? null),
        ));

        return MutationResultResource::created((int) $session->id);
    }

    public function update(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->records->session($record, $session, 'update');
        $this->zeroDurationToNull($request, 'sessionEdit_duration');
        $validated = $request->validate(
            SessionFormRules::caseSessionUpdateRules($record, BlankToNull::string($request->input('sessionEdit_progression'))),
            SessionFormRules::sharedSessionFieldMessages('sessionEdit'),
        );

        $this->sessions->updateSession($row, new UpdateSessionData(
            sessionDate: (string) $validated['sessionEdit_date'],
            durationMinutes: BlankToNull::int($validated['sessionEdit_duration'] ?? null),
            painLevelBefore: BlankToNull::int($validated['sessionEdit_pain_before'] ?? null),
            painLevelAfter: BlankToNull::int($validated['sessionEdit_pain_after'] ?? null),
            progressionEvaluation: BlankToNull::string($validated['sessionEdit_progression'] ?? null),
            notes: BlankToNull::string($validated['sessionEdit_notes'] ?? null),
            feedback: BlankToNull::string($validated['sessionEdit_feedback'] ?? null),
            treatment: BlankToNull::string($validated['sessionEdit_treatment'] ?? null),
        ));

        return MutationResultResource::updated();
    }

    public function destroy(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->records->session($record, $session, 'update');
        if ((string) $request->input('confirm') !== 'DELETE') {
            throw ValidationException::withMessages(['confirm' => 'Type DELETE to confirm.']);
        }
        $this->guard->authorizeSessionBelongsToCase((int) $row->id, (int) $record->id);
        Gate::authorize('delete', $row);
        $this->sessions->deleteSession($row);

        return MutationResultResource::deleted();
    }

    public function saveTreatment(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->records->session($record, $session, 'update');
        $validated = $request->validate(SessionFormRules::caseSessionTreatmentRules());
        $this->sessions->updateSession($row, new UpdateSessionData(
            sessionDate: $row->session_date->format('Y-m-d'),
            durationMinutes: $row->duration_minutes,
            painLevelBefore: $row->pain_level_before,
            painLevelAfter: $row->pain_level_after,
            progressionEvaluation: $row->progression_evaluation,
            notes: $row->notes,
            feedback: $row->feedback,
            treatment: BlankToNull::string($validated['sessionTreatmentDraft'] ?? null),
        ));

        return MutationResultResource::updated();
    }

    public function saveNotes(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->records->session($record, $session, 'update');
        $validated = $request->validate(SessionFormRules::caseSessionNotesRules());
        $this->sessions->updateSession($row, new UpdateSessionData(
            sessionDate: $row->session_date->format('Y-m-d'),
            durationMinutes: $row->duration_minutes,
            painLevelBefore: $row->pain_level_before,
            painLevelAfter: $row->pain_level_after,
            progressionEvaluation: $row->progression_evaluation,
            notes: BlankToNull::string($validated['sessionNotesDraft'] ?? null),
            feedback: BlankToNull::string($validated['sessionFeedbackDraft'] ?? null),
            treatment: $row->treatment,
        ));

        return MutationResultResource::updated();
    }

    public function storeExercise(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->records->session($record, $session, 'update');
        $validated = $request->validate(
            SessionFormRules::caseSessionExerciseRules(),
            SessionFormRules::exerciseFormMessages('exerciseForm'),
        );
        $exerciseId = $this->exerciseId((string) $validated['exerciseForm_exercise_id']);

        try {
            $added = $this->exercises->add(new AddExerciseToSessionData(
                sessionId: (int) $row->id,
                exerciseId: $exerciseId,
                sets: BlankToNull::int($validated['exerciseForm_sets'] ?? null),
                reps: BlankToNull::int($validated['exerciseForm_reps'] ?? null),
                weight: isset($validated['exerciseForm_weight']) ? (float) $validated['exerciseForm_weight'] : null,
                durationSeconds: BlankToNull::int($validated['exerciseForm_duration_seconds'] ?? null),
                equipment: BlankToNull::string($validated['exerciseForm_equipment'] ?? null),
                notes: BlankToNull::string($validated['exerciseForm_notes'] ?? null),
                timesPerDay: BlankToNull::int($validated['exerciseForm_times_per_day'] ?? null),
                daysPerWeek: BlankToNull::int($validated['exerciseForm_days_per_week'] ?? null),
                side: BlankToNull::string($validated['exerciseForm_side'] ?? null),
            ));
        } catch (InvalidSessionExerciseException $exception) {
            throw ValidationException::withMessages([
                'exerciseForm_exercise_id' => $exception->getMessage(),
            ]);
        }

        return MutationResultResource::created((int) $added->id);
    }

    public function updateExercise(Request $request, string $patient, string $case, string $session, string $exercise): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->records->session($record, $session, 'update');
        $logged = $this->sessionExercise($row, $exercise);
        $rules = SessionFormRules::caseSessionExerciseRules();
        $rules['exerciseForm_exercise_id'] = ['sometimes', 'string'];
        $validated = $request->validate($rules, SessionFormRules::exerciseFormMessages('exerciseForm'));
        $exerciseId = isset($validated['exerciseForm_exercise_id'])
            ? $this->exerciseId((string) $validated['exerciseForm_exercise_id'])
            : (int) $logged->exercise_id;

        try {
            $this->exercises->update($logged, new AddExerciseToSessionData(
                sessionId: (int) $row->id,
                exerciseId: $exerciseId,
                sets: BlankToNull::int($validated['exerciseForm_sets'] ?? null),
                reps: BlankToNull::int($validated['exerciseForm_reps'] ?? null),
                weight: isset($validated['exerciseForm_weight']) ? (float) $validated['exerciseForm_weight'] : null,
                durationSeconds: BlankToNull::int($validated['exerciseForm_duration_seconds'] ?? null),
                equipment: BlankToNull::string($validated['exerciseForm_equipment'] ?? null),
                notes: BlankToNull::string($validated['exerciseForm_notes'] ?? null),
                timesPerDay: BlankToNull::int($validated['exerciseForm_times_per_day'] ?? null),
                daysPerWeek: BlankToNull::int($validated['exerciseForm_days_per_week'] ?? null),
                side: BlankToNull::string($validated['exerciseForm_side'] ?? null),
            ));
        } catch (InvalidSessionExerciseException $exception) {
            throw ValidationException::withMessages([
                'exerciseForm_exercise_id' => $exception->getMessage(),
            ]);
        }

        return MutationResultResource::updated();
    }

    public function destroyExercise(string $patient, string $case, string $session, string $exercise): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->records->session($record, $session, 'update');
        $this->exercises->remove($this->sessionExercise($row, $exercise));

        return MutationResultResource::deleted();
    }

    public function storePayment(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->records->session($record, $session, 'update');
        Gate::authorize('create', Transaction::class);
        $owner = $record->patient;
        abort_if($owner === null, 404);
        $validated = $request->validate(
            SessionFormRules::caseSessionPaymentRules(),
            SessionFormRules::caseSessionPaymentMessages(),
        );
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
            throw ValidationException::withMessages(['payment' => $exception->getMessage()]);
        }

        return MutationResultResource::of(['recorded' => true], 201);
    }

    public function assignTemplate(Request $request, string $patient, string $case, string $session): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->records->session($record, $session, 'update');
        $validated = $request->validate(AssignTemplateRules::rules());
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
            throw ValidationException::withMessages(['template_id' => $exception->getMessage()]);
        }

        return MutationResultResource::updated();
    }

    /** A logged exercise of `$session`; another session's row (or an unknown id) is a 404. */
    private function sessionExercise(WorkoutSession $session, string $encrypted): SessionExercise
    {
        $row = $this->exercises->findById(EncryptedId::decode($encrypted));
        abort_if($row === null || (int) $row->session_id !== (int) $session->id, 404);

        return $row;
    }

    private function exerciseId(string $value): int
    {
        $id = EncryptedId::tryDecode($value);
        if ($id === null || ! $this->exerciseLibrary->isAssignableByPhysio((int) auth()->id(), $id)) {
            throw ValidationException::withMessages([
                'exerciseForm_exercise_id' => 'The selected exercise is invalid.',
            ]);
        }

        return $id;
    }

    private function zeroDurationToNull(Request $request, string $field): void
    {
        if ($request->input($field) === 0 || $request->input($field) === '0') {
            $request->merge([$field => null]);
        }
    }
}
