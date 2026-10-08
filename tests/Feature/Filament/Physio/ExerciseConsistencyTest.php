<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\ExerciseDetails;
use App\Filament\Physio\Pages\Exercises;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{user: User, patient: mixed, case: Injury, session: WorkoutSession}
 */
function consistencyFixture(): array
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    test()->actingAs($user);

    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'injury_date' => now()->subMonths(2)->format('Y-m-d'),
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subDay()->format('Y-m-d'),
    ]);

    return compact('user', 'patient', 'case', 'session');
}

function consistencyExercise(User $user, array $overrides = []): Exercise
{
    return Exercise::query()->create(array_merge([
        'name' => 'Consistency Exercise',
        'desc' => 'Library description',
        'instructions' => 'Keep the spine neutral',
        'video_url' => 'https://example.com/consistency',
        'target_munscle' => 'rectus_abdominis',
        'body_area' => 'core',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => 'Mat',
        'user_id' => $user->id,
        'is_default' => false,
        'is_active' => true,
    ], $overrides));
}

it('changes only assignment fields when a session row is edited with the pencil', function (): void {
    ['user' => $user, 'patient' => $patient, 'case' => $case, 'session' => $session] = consistencyFixture();
    $exercise = consistencyExercise($user);
    $row = SessionExercise::query()->create([
        'session_id' => $session->id,
        'exercise_id' => $exercise->id,
        'sets' => 3,
        'reps' => 10,
        'eequipment' => 'Row equipment',
        'notes' => 'Row note',
    ]);
    $libraryBefore = $exercise->fresh()->getAttributes();

    Livewire::test(CaseSessionPanel::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->call('editExercise', (int) $row->id)
        ->set('exerciseEditForm_sets', 5)
        ->set('exerciseEditForm_reps', 12)
        ->set('exerciseEditForm_weight', 7.5)
        ->set('exerciseEditForm_duration_seconds', 60)
        ->set('exerciseEditForm_equipment', 'Changed row equipment')
        ->set('exerciseEditForm_notes', 'Changed row note')
        ->call('updateExercise')
        ->assertHasNoErrors();

    $row->refresh();

    expect((int) $row->sets)->toBe(5)
        ->and((int) $row->reps)->toBe(12)
        ->and((float) $row->weight)->toBe(7.5)
        ->and((int) $row->duration_seconds)->toBe(60)
        ->and($row->eequipment)->toBe('Changed row equipment')
        ->and($row->notes)->toBe('Changed row note')
        ->and((int) $row->exercise_id)->toBe((int) $exercise->id)
        ->and($exercise->fresh()->getAttributes())->toBe($libraryBefore);
});

it('shows every saved field, including the video link, on the exercise view', function (): void {
    ['user' => $user] = consistencyFixture();
    $exercise = consistencyExercise($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->assertSee('Consistency Exercise')
        ->assertSee('Library description')
        ->assertSee('Keep the spine neutral')
        ->assertSee('Mat')
        ->assertSee(ExerciseBodyAreas::label('core'))
        ->assertSee(ExerciseTargetMuscles::label('rectus_abdominis'))
        ->assertSee(ExerciseDifficultyLevels::label('beginner'))
        ->assertSee('Watch exercise video')
        ->assertSee('href="https://example.com/consistency"', false);
});

it('accepts a null difficulty on physio create from the library and the session modal', function (): void {
    ['user' => $user, 'patient' => $patient, 'case' => $case, 'session' => $session] = consistencyFixture();

    $payload = [
        'name' => 'No Difficulty Library',
        'desc' => '',
        'instructions' => '',
        'video_url' => '',
        'target_munscle' => 'Not specified',
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'Not specified',
        'equipment_needed' => '',
        'is_active' => true,
    ];

    Livewire::test(Exercises::class)
        ->set('createData', $payload)
        ->call('submitCreateExercise')
        ->assertHasNoErrors();

    Livewire::test(SessionExerciseLogModal::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->set('createData', array_merge($payload, ['name' => 'No Difficulty Session']))
        ->call('submitCreateExercise')
        ->assertHasNoErrors();

    foreach (['No Difficulty Library', 'No Difficulty Session'] as $name) {
        $row = Exercise::query()->where('name', $name)->firstOrFail();
        expect($row->difficulety_klevel)->toBeNull()
            ->and((int) $row->user_id)->toBe((int) $user->id);
    }
});

it('accepts a null difficulty on physio edit from the library and the details page', function (): void {
    ['user' => $user] = consistencyFixture();
    $exercise = consistencyExercise($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->id)
        ->set('editData.difficulety_klevel', 'Not specified')
        ->call('saveEditExercise');

    expect($exercise->fresh()->difficulety_klevel)->toBeNull();

    $exercise->update(['difficulety_klevel' => 'advanced']);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->set('editData.difficulety_klevel', 'Not specified')
        ->call('updateExerciseFromForm')
        ->assertHasNoErrors();

    expect($exercise->fresh()->difficulety_klevel)->toBeNull();
});

it('renders no required marker on the difficulty field of the shared physio form', function (): void {
    ['user' => $user] = consistencyFixture();
    $exercise = consistencyExercise($user);

    $html = Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->html();

    expect($html)->toMatch('/for="physio-edit-exercise-difficulty" class="tm-label">Difficulty<\/label>/');
});

it('renders a stored legacy option server-side in the shared form on the details page', function (): void {
    ['user' => $user] = consistencyFixture();
    $exercise = consistencyExercise($user, ['body_area' => 'thoracic']);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->assertSeeHtml('<option value="thoracic" selected>thoracic</option>');
});

it('uses one picker method on the modal and the panel, with optional filters and keep id', function (): void {
    ['user' => $user, 'patient' => $patient, 'case' => $case, 'session' => $session] = consistencyFixture();
    $shoulder = consistencyExercise($user, ['name' => 'Picker Shoulder', 'body_area' => 'shoulder']);
    $knee = consistencyExercise($user, ['name' => 'Picker Knee', 'body_area' => 'knee']);
    $assigned = consistencyExercise($user, ['name' => 'Picker Assigned', 'body_area' => 'knee']);
    SessionExercise::query()->create(['session_id' => $session->id, 'exercise_id' => $assigned->id]);

    $modal = Livewire::test(SessionExerciseLogModal::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])->instance();
    $panel = Livewire::test(CaseSessionPanel::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])->instance();

    foreach ([$modal, $panel] as $component) {
        $ids = $component->availableExercisesForSelect()->pluck('id')->all();
        expect($ids)->toContain((int) $shoulder->id, (int) $knee->id)
            ->and($ids)->not->toContain((int) $assigned->id);

        $filtered = $component->availableExercisesForSelect(bodyArea: 'shoulder')->pluck('id')->all();
        expect($filtered)->toContain((int) $shoulder->id)
            ->and($filtered)->not->toContain((int) $knee->id);

        $kept = $component->availableExercisesForSelect((int) $assigned->id)->pluck('id')->all();
        expect($kept)->toContain((int) $assigned->id);
    }
});
