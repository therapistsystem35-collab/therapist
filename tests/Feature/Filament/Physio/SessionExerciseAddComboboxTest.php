<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function addComboboxTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

/**
 * @return array{patient: mixed, case: Injury, session: WorkoutSession}
 */
function addComboboxFixture(User $user): array
{
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'injury_date' => now()->subMonths(2)->format('Y-m-d'),
        'title' => 'Add Combobox Case',
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subDay()->format('Y-m-d'),
    ]);

    return compact('patient', 'case', 'session');
}

function addComboboxExercise(string $name, bool $isDefault = true, bool $isActive = true, ?int $ownerUserId = null): Exercise
{
    return Exercise::query()->create([
        'name' => $name,
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $ownerUserId,
        'is_default' => $isDefault,
        'is_active' => $isActive,
    ]);
}

function addComboboxModal(array $fixture): Testable
{
    return Livewire::test(SessionExerciseLogModal::class, [
        'patientId' => (int) $fixture['patient']->id,
        'caseId' => (int) $fixture['case']->id,
        'sessionId' => (int) $fixture['session']->id,
    ]);
}

/**
 * @return array<int, array<string, mixed>>
 */
function addComboboxRows(int $sessionId): array
{
    return SessionExercise::query()
        ->where('session_id', $sessionId)
        ->orderBy('id')
        ->get(['id', 'exercise_id', 'sets', 'reps', 'updated_at'])
        ->map(static fn (SessionExercise $row): array => [
            'id' => (int) $row->id,
            'exercise_id' => (int) $row->exercise_id,
            'sets' => $row->sets,
            'reps' => $row->reps,
            'updated_at' => (string) $row->updated_at,
        ])
        ->all();
}

it('rejects a null exercise id with the required error and writes nothing', function (): void {
    $user = addComboboxTherapist();
    $fixture = addComboboxFixture($user);
    $this->actingAs($user);

    addComboboxModal($fixture)
        ->set('exerciseForm_exercise_id', null)
        ->call('saveExercise')
        ->assertHasErrors(['exerciseForm_exercise_id' => 'required'])
        ->assertSee('Please select an exercise.');

    expect(SessionExercise::query()->where('session_id', $fixture['session']->id)->count())->toBe(0);
});

it('leaves existing rows untouched when the exercise is already assigned', function (): void {
    $user = addComboboxTherapist();
    $fixture = addComboboxFixture($user);
    $this->actingAs($user);
    $sessionId = (int) $fixture['session']->id;

    $assigned = addComboboxExercise('Band Hip Lift');
    $other = addComboboxExercise('Clamshell Raise');
    SessionExercise::query()->create(['session_id' => $sessionId, 'exercise_id' => $assigned->id, 'sets' => 3, 'reps' => 12]);
    SessionExercise::query()->create(['session_id' => $sessionId, 'exercise_id' => $other->id, 'sets' => 2, 'reps' => 8]);
    $before = addComboboxRows($sessionId);

    addComboboxModal($fixture)
        ->set('exerciseForm_exercise_id', (int) $assigned->id)
        ->set('exerciseForm_sets', 5)
        ->set('exerciseForm_reps', 20)
        ->call('saveExercise')
        ->assertHasErrors(['exerciseForm_exercise_id']);

    expect(addComboboxRows($sessionId))->toBe($before);
});

it('keeps every existing row id when a new exercise is added', function (): void {
    $user = addComboboxTherapist();
    $fixture = addComboboxFixture($user);
    $this->actingAs($user);
    $sessionId = (int) $fixture['session']->id;

    foreach (['Bird Dog Hold', 'Glute Bridge Hold', 'Side Plank Hold', 'Wall Angel Hold', 'Cat Cow Hold'] as $name) {
        SessionExercise::query()->create([
            'session_id' => $sessionId,
            'exercise_id' => addComboboxExercise($name)->id,
            'sets' => 3,
            'reps' => 10,
        ]);
    }
    $before = addComboboxRows($sessionId);
    $new = addComboboxExercise('Band Hip Lift');

    addComboboxModal($fixture)
        ->set('exerciseForm_exercise_id', (int) $new->id)
        ->call('saveExercise')
        ->assertHasNoErrors()
        ->assertDispatched('session-exercises-changed')
        ->assertDispatched('close-add-session-exercise-modal')
        ->assertSet('exerciseForm_exercise_id', null);

    $after = addComboboxRows($sessionId);

    expect($after)->toHaveCount(6)
        ->and(array_slice($after, 0, 5))->toBe($before)
        ->and($after[5]['exercise_id'])->toBe((int) $new->id);
});

it('keeps a selected exercise that is outside the unsearched picker list', function (): void {
    $user = addComboboxTherapist();
    $fixture = addComboboxFixture($user);
    $this->actingAs($user);

    // 40 names sorting before "Z…" fill the unsearched picker page.
    foreach (range(1, 40) as $i) {
        addComboboxExercise(sprintf('A Filler %02d', $i));
    }
    $late = addComboboxExercise('Zz Band Hip Lift');

    $component = addComboboxModal($fixture);
    $unsearchedIds = collect($component->instance()->searchSessionExerciseOptions(''))->pluck('id')->all();

    expect($unsearchedIds)->not->toContain((int) $late->id);

    $component
        ->set('exerciseForm_exercise_id', (int) $late->id)
        ->assertHasNoErrors()
        ->assertSet('exerciseForm_exercise_id', (int) $late->id)
        ->call('saveExercise')
        ->assertHasNoErrors();

    expect(SessionExercise::query()
        ->where('session_id', $fixture['session']->id)
        ->where('exercise_id', $late->id)
        ->exists())->toBeTrue();
});

it('drops an exercise from the picker once it is assigned', function (): void {
    $user = addComboboxTherapist();
    $fixture = addComboboxFixture($user);
    $this->actingAs($user);
    $exercise = addComboboxExercise('Band Hip Lift');

    $component = addComboboxModal($fixture);
    expect(collect($component->instance()->searchSessionExerciseOptions(''))->pluck('id')->all())
        ->toContain((int) $exercise->id);

    $component
        ->set('exerciseForm_exercise_id', (int) $exercise->id)
        ->call('saveExercise')
        ->assertHasNoErrors();

    expect(collect($component->instance()->searchSessionExerciseOptions(''))->pluck('id')->all())
        ->not->toContain((int) $exercise->id);
});

it('resolves a selected label only for exercises the therapist may assign', function (): void {
    $user = addComboboxTherapist();
    $fixture = addComboboxFixture($user);
    $this->actingAs($user);
    $otherTherapist = addComboboxTherapist();

    $default = addComboboxExercise('Band Hip Lift');
    $inactiveDefault = addComboboxExercise('Retired Default', isActive: false);
    $foreignPrivate = addComboboxExercise('Foreign Private', isDefault: false, ownerUserId: (int) $otherTherapist->id);
    $ownPrivate = addComboboxExercise('Own Private', isDefault: false, ownerUserId: (int) $user->id);

    $modal = addComboboxModal($fixture)->instance();

    expect($modal->sessionExerciseOptionLabel((int) $default->id))->toBe('Band Hip Lift')
        ->and($modal->sessionExerciseOptionLabel((int) $ownPrivate->id))->toBe('Own Private')
        ->and($modal->sessionExerciseOptionLabel((int) $inactiveDefault->id))->toBeNull()
        ->and($modal->sessionExerciseOptionLabel((int) $foreignPrivate->id))->toBeNull()
        ->and($modal->sessionExerciseOptionLabel(999999))->toBeNull();
});

it('renders the add form without wire:ignore so field errors can re-render', function (): void {
    // wire:ignore lives on the picker wrapper (filters + combobox) only.
    $user = addComboboxTherapist();
    $fixture = addComboboxFixture($user);
    $this->actingAs($user);

    $html = addComboboxModal($fixture)->html();

    // The same component also renders the create-exercise modal, whose form is
    // still wire:ignore; slice out the add form's opening tag only.
    $submitAt = strpos($html, '$wire.saveExercise()');
    expect($submitAt)->not->toBeFalse();

    $beforeSubmit = substr($html, 0, (int) $submitAt);
    $addFormTag = substr($beforeSubmit, (int) strrpos($beforeSubmit, '<form'));

    expect($addFormTag)->toStartWith('<form')
        ->and($addFormTag)->not->toContain('wire:ignore')
        ->and($html)->toMatch('/class="at-exercise-finder"\s+wire:ignore/');
});
