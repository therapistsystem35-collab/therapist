<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\ExerciseDetails;
use Livewire\Livewire;

it('renders the admin exercise details page with all general info for a default active exercise', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Lateral Band Walk',
        'desc' => 'Glute activation with mini-band.',
        'instructions' => "Stand shoulder-width.\nStep laterally for 10 reps each side.",
        'target_munscle' => 'Glutes',
        'body_area' => 'Hip',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => 'Mini band',
        'is_active' => true,
        'is_default' => true,
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    $response->assertOk();
    $response->assertSee('Lateral Band Walk', false);
    $response->assertSee('Glute activation with mini-band.', false);
    $response->assertSee('Step laterally for 10 reps each side.', false);
    $response->assertSee('Glutes', false);
    $response->assertSee('Hip', false);
    $response->assertSee('beginner', false);
    $response->assertSee('Mini band', false);
    $response->assertSee('Active', false);
    $response->assertSee('Default library', false);
    $response->assertSee('Classification', false);
    $response->assertSee('Library status', false);
    $response->assertSee('Audit', false);
});

it('renders dashes and inactive/custom badges when fields are null', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Bare Stance',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => false,
        'is_default' => false,
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    $response->assertOk();
    $response->assertSee('Bare Stance', false);
    $response->assertSee('Inactive', false);
    $response->assertSee('Custom', false);
    $response->assertSee('—', false);
});

it('renders the audit timestamps for the exercise', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Probe Exercise',
        'desc' => 'short',
        'instructions' => 'do it',
        'target_munscle' => 'Quadriceps',
        'body_area' => 'Knee',
        'difficulety_klevel' => 'intermediate',
        'equipment_needed' => 'Resistance band',
        'is_active' => true,
        'is_default' => false,
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    $response->assertOk();
    $response->assertSee('Created', false);
    $response->assertSee('Last updated', false);
    $response->assertSee('#'.$exercise->getKey(), false);
    $response->assertSee($exercise->created_at?->format('M j, Y') ?? 'never', false);
});

it('returns 404 when the exercise id query parameter is missing', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details');

    $response->assertNotFound();
});

it('returns 404 when the exercise does not exist', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id=999999');

    $response->assertNotFound();
});

it('forbids non-admins from accessing the admin exercise details page', function (): void {
    $physio = User::factory()->therapist()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Locked Out Movement',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $response = $this->actingAs($physio)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    expect($response->getStatusCode())->toBeIn([302, 403, 404]);
});

it('renders edit and delete actions on the admin details page', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Buttons Probe',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    $response->assertOk();
    $response->assertSee('pcd-btn--secondary-blue', false);
    $response->assertSee('pcd-btn--secondary-red', false);
    $response->assertSee('Delete exercise?', false);
});

it('renders the session usage section shell with stats and filters', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Unused In Sessions',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->getKey());

    $response->assertOk();
    $response->assertSee('Session usage', false);
    $response->assertSee('Matching records', false);
    $response->assertSee('Unique sessions', false);
    $response->assertSee('Search patient or therapist name', false);
});

it('loads empty session usage data when the exercise is not used in sessions', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Unused In Sessions',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->call('loadSessionUsage', (int) $exercise->getKey(), 1, [])
        ->assertReturned(fn (array $result): bool => ($result['ok'] ?? false) === true
            && ($result['rows'] ?? null) === []
            && ($result['stats']['total'] ?? -1) === 0
            && ($result['pagination']['per_page'] ?? 0) === 50);
});

it('loads paginated session exercise usage rows with patient, therapist, and session context', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $patient = User::factory()->patient()->create([
        'first_name' => 'Casey',
        'last_name' => 'Patient',
    ]);
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Taylor',
        'middle_name' => null,
        'last_name' => 'Therapist',
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Used In Session',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $injury = Injury::query()->create([
        'user_id' => $patient->getKey(),
        'therapist_id' => $therapist->getKey(),
    ]);

    $session = WorkoutSession::query()->create([
        'injury_id' => $injury->getKey(),
        'therapist_id' => $therapist->getKey(),
        'session_date' => '2026-05-10',
    ]);

    $sessionExercise = SessionExercise::query()->create([
        'session_id' => $session->getKey(),
        'exercise_id' => $exercise->getKey(),
    ]);

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->call('loadSessionUsage', (int) $exercise->getKey(), 1, [])
        ->assertReturned(function (array $result) use ($patient, $injury, $session, $sessionExercise): bool {
            if (($result['ok'] ?? false) !== true) {
                return false;
            }

            $row = $result['rows'][0] ?? null;

            return is_array($row)
                && ($row['session_exercise_id'] ?? null) === (int) $sessionExercise->getKey()
                && ($row['patient_user_id'] ?? null) === (int) $patient->getKey()
                && ($row['therapist_name'] ?? '') === 'Taylor Therapist'
                && ($row['injury_id'] ?? null) === (int) $injury->getKey()
                && ($row['session_id'] ?? null) === (int) $session->getKey()
                && ($row['date'] ?? '') === 'May 10, 2026'
                && ($result['stats']['total'] ?? 0) === 1
                && ($result['stats']['unique_patients'] ?? 0) === 1
                && ($result['stats']['unique_sessions'] ?? 0) === 1
                && ($result['pagination']['per_page'] ?? 0) === 50;
        });
});

it('filters session usage rows by patient id', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $patientA = User::factory()->patient()->create();
    $patientB = User::factory()->patient()->create();
    $therapist = User::factory()->therapist()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Filtered Usage',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    foreach ([$patientA, $patientB] as $patient) {
        $injury = Injury::query()->create([
            'user_id' => $patient->getKey(),
            'therapist_id' => $therapist->getKey(),
        ]);

        $session = WorkoutSession::query()->create([
            'injury_id' => $injury->getKey(),
            'therapist_id' => $therapist->getKey(),
            'session_date' => '2026-05-12',
        ]);

        SessionExercise::query()->create([
            'session_id' => $session->getKey(),
            'exercise_id' => $exercise->getKey(),
        ]);
    }

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->call('loadSessionUsage', (int) $exercise->getKey(), 1, [
            'patient_user_id' => (string) $patientA->getKey(),
        ])
        ->assertReturned(fn (array $result): bool => ($result['stats']['total'] ?? 0) === 1
            && ($result['rows'][0]['patient_user_id'] ?? null) === (int) $patientA->getKey());
});

it('chains session usage filters so a later therapist filter replaces stale results from an earlier one', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $patientAlpha = User::factory()->patient()->create([
        'first_name' => 'UniqueAlpha',
        'last_name' => 'Patient',
    ]);
    $patientBeta = User::factory()->patient()->create([
        'first_name' => 'UniqueBeta',
        'last_name' => 'Patient',
    ]);
    $therapistAlpha = User::factory()->therapist()->create([
        'first_name' => 'Alpha',
        'last_name' => 'Therapist',
    ]);
    $therapistBeta = User::factory()->therapist()->create([
        'first_name' => 'Beta',
        'last_name' => 'Therapist',
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Chained Filter Exercise',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    foreach ([
        [$patientAlpha, $therapistAlpha],
        [$patientBeta, $therapistBeta],
    ] as [$patient, $therapist]) {
        $injury = Injury::query()->create([
            'user_id' => $patient->getKey(),
            'therapist_id' => $therapist->getKey(),
        ]);

        $session = WorkoutSession::query()->create([
            'injury_id' => $injury->getKey(),
            'therapist_id' => $therapist->getKey(),
            'session_date' => '2026-05-15',
        ]);

        SessionExercise::query()->create([
            'session_id' => $session->getKey(),
            'exercise_id' => $exercise->getKey(),
        ]);
    }

    $exerciseId = (int) $exercise->getKey();
    $exerciseDetailsTest = static fn (): \Livewire\Features\SupportTesting\Testable => Livewire::test(
        ExerciseDetails::class,
        ['exerciseId' => $exerciseId],
    );

    $exerciseDetailsTest()
        ->call('loadSessionUsage', $exerciseId, 1, [
            'therapist_id' => (string) $therapistAlpha->getKey(),
        ])
        ->assertReturned(fn (array $result): bool => ($result['stats']['total'] ?? 0) === 1
            && ($result['rows'][0]['patient_user_id'] ?? null) === (int) $patientAlpha->getKey());

    $exerciseDetailsTest()
        ->call('loadSessionUsage', $exerciseId, 1, [
            'therapist_id' => (string) $therapistBeta->getKey(),
        ])
        ->assertReturned(fn (array $result): bool => ($result['stats']['total'] ?? 0) === 1
            && ($result['rows'][0]['patient_user_id'] ?? null) === (int) $patientBeta->getKey()
            && ($result['rows'][0]['patient_user_id'] ?? null) !== (int) $patientAlpha->getKey());

    $exerciseDetailsTest()
        ->call('loadSessionUsage', $exerciseId, 1, [
            'therapist_id' => (string) $therapistAlpha->getKey(),
            'search' => 'UniqueBeta',
        ])
        ->assertReturned(fn (array $result): bool => ($result['stats']['total'] ?? 0) === 0
            && ($result['rows'] ?? []) === []);
});

it('exposes can_delete on the details payload when no session exercises reference the row', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Deletable Details Row',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->assertSet('exercise.can_delete', true)
        ->assertSet('exercise.session_exercise_count', 0);
});

it('deletes an exercise from the admin details page when allowed', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Gone After Delete',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->call('confirmDeleteExercise')
        ->assertRedirect();

    expect(Exercise::query()->find($exercise->getKey()))->toBeNull();
});

it('includes current custom target muscle and body area in the details edit modal options', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Custom Classification Probe',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'Rhomboids',
        'body_area' => 'Elbow',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
    ]);

    $component = Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()]);

    $filterOptions = $component->get('adminExerciseFilterOptions');

    expect($filterOptions['target_muscles'])->toContain('Rhomboids')
        ->and($filterOptions['body_areas'])->toContain('Elbow');
});

it('updates the exercise via the admin details Livewire method and persists the change', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Original Stance',
        'desc' => 'old',
        'instructions' => null,
        'target_munscle' => 'Quadriceps',
        'body_area' => 'Knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => 'Band',
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->set('editData', adminExerciseFormPayload([
            'name' => 'Renamed Stance',
            'desc' => 'new desc',
            'instructions' => 'Brace core.',
            'target_munscle' => 'gluteus_maximus',
            'body_area' => 'Hip',
            'difficulety_klevel' => 'advanced',
            'equipment_needed' => 'Resistance band',
            'is_active' => false,
            'is_default' => false,
        ]))
        ->call('updateExercise');

    $exercise->refresh();

    expect($exercise->name)->toBe('Renamed Stance')
        ->and($exercise->desc)->toBe('new desc')
        ->and($exercise->instructions)->toBe('Brace core.')
        ->and($exercise->target_munscle)->toBe('gluteus_maximus')
        ->and($exercise->body_area)->toBe('Hip')
        ->and($exercise->difficulety_klevel)->toBe('advanced')
        ->and($exercise->equipment_needed)->toBe('Resistance band')
        ->and((bool) $exercise->is_active)->toBeFalse()
        ->and((bool) $exercise->is_default)->toBeTrue();
});

it('does not update when admin details validation fails on the edit form', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Stays The Same',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->set('editData', adminExerciseFormPayload(['name' => '']))
        ->call('updateExercise');

    $exercise->refresh();

    expect($exercise->name)->toBe('Stays The Same');
});

it('maps Not specified to null when updating from the details page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $exercise = Exercise::query()->create([
        'name' => 'Reset Probe',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'Quadriceps',
        'body_area' => 'Knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => 'Band',
        'is_active' => true,
        'is_default' => true,
    ]);

    Livewire::test(ExerciseDetails::class, ['exerciseId' => (int) $exercise->getKey()])
        ->set('editData', adminExerciseFormPayload(['name' => 'Reset Probe']))
        ->call('updateExercise');

    $exercise->refresh();

    expect($exercise->target_munscle)->toBeNull()
        ->and($exercise->body_area)->toBeNull()
        ->and($exercise->difficulety_klevel)->toBeNull()
        ->and($exercise->equipment_needed)->toBeNull();
});
