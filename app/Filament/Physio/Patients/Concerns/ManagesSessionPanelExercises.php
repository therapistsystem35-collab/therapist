<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Requests\SessionFormRules;
use App\Domains\Sessions\Services\SessionExerciseService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * Inline session-exercise table: pagination, edit row, remove confirm.
 * Add/create modals live in SessionExerciseLogModal (Phase 18 Slice C).
 */
trait ManagesSessionPanelExercises
{
    use GuardsAssignableExercise;

    /**
     * #[Locked] — security identifier. Used by updateExercise() to look
     * up the row being edited; a tampered value could otherwise let a
     * therapist edit a session-exercise that does not belong to this
     * session. Set only via editExercise(int $id) after the
     * belongs-to-session guard succeeds.
     */
    #[Locked]
    public ?int $editingExerciseId = null;

    public ?int $exerciseEditForm_exercise_id = null;

    public ?int $exerciseEditForm_sets = null;

    public ?int $exerciseEditForm_reps = null;

    public ?float $exerciseEditForm_weight = null;

    public ?int $exerciseEditForm_duration_seconds = null;

    public ?string $exerciseEditForm_equipment = null;

    public ?string $exerciseEditForm_notes = null;

    /**
     * #[Locked] — same reasoning as $editingExerciseId. Set only via
     * confirmRemoveExercise(int $id) once the belongs-to-session guard
     * has run.
     */
    #[Locked]
    public ?int $deletingExerciseId = null;

    public int $exercisePage = 1;

    public int $exercisePerPage = 10;

    public string $exercisePickerSearch = '';

    /** @var list<int> */
    private const EXERCISE_PER_PAGE_OPTIONS = [10, 25, 50];

    private const int EXERCISE_PICKER_LIMIT = 40;

    #[On('session-exercises-changed')]
    public function refreshSessionExercises(): void
    {
        unset($this->exercises);
        $this->exercisePage = $this->exercisesLastPage;
    }

    public function getExercisesProperty(): Collection
    {
        if ($this->sessionId <= 0) {
            return new Collection;
        }

        return app(SessionExerciseService::class)
            ->listForSession($this->sessionId);
    }

    public function getExercisesTotalProperty(): int
    {
        return $this->exercises->count();
    }

    public function getExercisesLastPageProperty(): int
    {
        return max(1, (int) ceil($this->exercisesTotal / max(1, $this->exercisePerPage)));
    }

    public function getEffectiveExercisePageProperty(): int
    {
        return max(1, min($this->exercisePage, $this->exercisesLastPage));
    }

    public function getPaginatedExercisesProperty(): Collection
    {
        $offset = ($this->effectiveExercisePage - 1) * $this->exercisePerPage;

        return $this->exercises
            ->slice($offset, $this->exercisePerPage)
            ->values();
    }

    /**
     * @return list<int>
     */
    public function getExercisePerPageOptionsProperty(): array
    {
        return self::EXERCISE_PER_PAGE_OPTIONS;
    }

    public function updatedExercisePerPage(): void
    {
        if (! in_array($this->exercisePerPage, self::EXERCISE_PER_PAGE_OPTIONS, true)) {
            $this->exercisePerPage = self::EXERCISE_PER_PAGE_OPTIONS[0];
        }

        $this->exercisePage = 1;
    }

    public function gotoExercisePage(int $page): void
    {
        $this->exercisePage = max(1, min($page, $this->exercisesLastPage));
    }

    /**
     * Exercises not yet assigned to this session. When editing, pass the
     * current library exercise id so it remains selectable.
     */
    public function availableExercisesForSelect(?int $keepExerciseId = null): Collection
    {
        $assignedIds = $this->exercises
            ->pluck('exercise_id')
            ->filter(static fn ($id): bool => $id !== null)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($keepExerciseId !== null) {
            $assignedIds = $assignedIds->filter(
                static fn (int $id): bool => $id !== $keepExerciseId
            );
        }

        $repo = app(ExerciseRepository::class);
        $results = $repo
            ->paginateOrSearchForPhysioSessionPicker(
                $this->therapistUserId(),
                $this->exercisePickerSearch,
                self::EXERCISE_PICKER_LIMIT,
            )
            ->filter(static fn ($exercise): bool => ! $assignedIds->contains((int) $exercise->id))
            ->values();

        if ($keepExerciseId !== null && ! $results->contains(
            static fn ($exercise): bool => (int) $exercise->id === $keepExerciseId
        )) {
            $kept = $repo->findById($keepExerciseId);
            if ($kept !== null) {
                $results->prepend($kept);
            }
        }

        return $results;
    }

    /**
     * Ownership guard for the inline exercise editor.
     *
     * The previous implementation set $editingExerciseId from a plain
     * wire:click and trusted it on the subsequent updateExercise()
     * call. A tampered Livewire payload could swap the id to a
     * SessionExercise belonging to a different session (and therefore
     * a different therapist). findOwnedSessionExercise() is the
     * authoritative belongs-to-session check; the #[Locked] attribute
     * on $editingExerciseId is the defence in depth that stops the
     * client from rewriting the id between this call and the next.
     */
    public function editExercise(int $exerciseId): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $exercise = $this->findOwnedSessionExercise($exerciseId);

        $this->gotoExercisePageFor($exerciseId);
        $this->editingExerciseId = $exerciseId;
        $this->exercisePickerSearch = '';
        $this->exerciseEditForm_exercise_id = $exercise->exercise_id;
        $this->exerciseEditForm_sets = $exercise->sets;
        $this->exerciseEditForm_reps = $exercise->reps;
        $this->exerciseEditForm_weight = $exercise->weight;
        $this->exerciseEditForm_duration_seconds = $exercise->duration_seconds;
        $this->exerciseEditForm_equipment = $exercise->eequipment;
        $this->exerciseEditForm_notes = $exercise->notes;
    }

    public function cancelEditExercise(): void
    {
        $this->editingExerciseId = null;
        $this->exercisePickerSearch = '';
    }

    public function updateExercise(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->editingExerciseId === null) {
            return;
        }

        $session = $this->ensureSession();
        $this->authorize('update', $session);

        $this->validate(
            SessionFormRules::exerciseFormRules('exerciseEditForm'),
            SessionFormRules::exerciseFormMessages('exerciseEditForm'),
        );

        $sessionExercise = $this->findOwnedSessionExercise((int) $this->editingExerciseId);

        // Swapping to a different library exercise is a new assignment; keeping
        // the same one must work even if it has since been deactivated.
        if ((int) $sessionExercise->exercise_id !== (int) $this->exerciseEditForm_exercise_id) {
            $this->assertAssignable(
                $this->therapistUserId(),
                (int) $this->exerciseEditForm_exercise_id,
                'exerciseEditForm_exercise_id',
            );
        }

        $data = new AddExerciseToSessionData(
            sessionId: $this->sessionId,
            exerciseId: (int) $this->exerciseEditForm_exercise_id,
            sets: $this->exerciseEditForm_sets,
            reps: $this->exerciseEditForm_reps,
            weight: $this->exerciseEditForm_weight,
            durationSeconds: $this->exerciseEditForm_duration_seconds,
            equipment: $this->exerciseEditForm_equipment,
            notes: $this->exerciseEditForm_notes,
        );

        try {
            app(SessionExerciseService::class)->update($sessionExercise, $data);
        } catch (InvalidSessionExerciseException $exception) {
            throw ValidationException::withMessages([
                'exerciseEditForm_exercise_id' => $exception->getMessage(),
            ]);
        }

        $this->editingExerciseId = null;
        $this->notifySuccess('Exercise updated.');
    }

    /**
     * Ownership guard for the inline delete-confirm row.
     *
     * Same reasoning as editExercise(): set the id only after the
     * belongs-to-session check passes, so a tampered payload between
     * this confirm and removeExercise() still bounces off the locked
     * id and the second guard inside removeExercise().
     */
    public function confirmRemoveExercise(int $exerciseId): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->findOwnedSessionExercise($exerciseId);

        $this->gotoExercisePageFor($exerciseId);
        $this->deletingExerciseId = $exerciseId;
    }

    public function cancelRemoveExercise(): void
    {
        $this->deletingExerciseId = null;
    }

    public function removeExercise(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->deletingExerciseId === null) {
            return;
        }

        $session = $this->ensureSession();
        $this->authorize('update', $session);

        $sessionExercise = $this->findOwnedSessionExercise((int) $this->deletingExerciseId);

        app(SessionExerciseService::class)->remove($sessionExercise);

        $this->deletingExerciseId = null;

        if ($this->exercisePage > $this->exercisesLastPage) {
            $this->exercisePage = $this->exercisesLastPage;
        }

        $this->notifySuccess('Exercise removed.');
    }

    private function findOwnedSessionExercise(int $sessionExerciseId): SessionExercise
    {
        $sessionExercise = app(SessionExerciseService::class)->findById($sessionExerciseId);

        abort_unless(
            $sessionExercise !== null && (int) $sessionExercise->session_id === $this->sessionId,
            403,
        );

        return $sessionExercise;
    }

    private function gotoExercisePageFor(int $sessionExerciseId): void
    {
        $index = $this->exercises->search(
            static fn (SessionExercise $exercise): bool => $exercise->id === $sessionExerciseId
        );

        if ($index === false) {
            return;
        }

        $this->exercisePage = (int) floor(((int) $index) / max(1, $this->exercisePerPage)) + 1;
    }
}
