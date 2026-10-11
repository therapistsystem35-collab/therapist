<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @return array{user: User, modal: Testable}
 */
function sessionCreateFlowModal(): array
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

    $modal = Livewire::test(SessionExerciseLogModal::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ]);

    return ['user' => $user, 'modal' => $modal];
}

/**
 * @return array<string, mixed>
 */
function sessionCreateFlowPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Session Created Exercise',
        'desc' => 'Created from a session',
        'instructions' => 'Slow and controlled',
        'video_url' => 'https://example.com/session-video',
        'target_munscle' => 'Not specified',
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => 'Resistance band',
        'is_active' => true,
    ], $overrides);
}

it('creates an exercise from the session modal with the video url and every field', function (): void {
    ['user' => $user, 'modal' => $modal] = sessionCreateFlowModal();

    $modal->set('createData', sessionCreateFlowPayload())
        ->call('submitCreateExercise')
        ->assertHasNoErrors();

    $row = Exercise::query()->where('name', 'Session Created Exercise')->firstOrFail();

    expect($row->video_url)->toBe('https://example.com/session-video')
        ->and($row->desc)->toBe('Created from a session')
        ->and($row->instructions)->toBe('Slow and controlled')
        ->and($row->body_area)->toBe('shoulder')
        ->and($row->difficulety_klevel)->toBe('beginner')
        ->and($row->equipment_needed)->toBe('Resistance band')
        ->and((bool) $row->is_active)->toBeTrue()
        ->and((int) $row->user_id)->toBe((int) $user->id)
        ->and((bool) $row->is_default)->toBeFalse();
});

it('preselects the new exercise in Add Exercise and lists it in the picker', function (): void {
    ['modal' => $modal] = sessionCreateFlowModal();

    $modal->set('createData', sessionCreateFlowPayload())
        ->call('submitCreateExercise')
        ->assertDispatched('close-session-create-exercise-modal')
        ->assertDispatched('open-add-session-exercise-modal');

    $row = Exercise::query()->where('name', 'Session Created Exercise')->firstOrFail();

    $modal->assertSet('exerciseForm_exercise_id', (int) $row->id);

    $ids = array_column($modal->instance()->exercisePickerRows(), 'id');

    expect($ids)->toContain((int) $row->id);
});

it('lists an exercise created from the library in the session picker', function (): void {
    ['user' => $user, 'modal' => $modal] = sessionCreateFlowModal();

    $row = Exercise::query()->create([
        'name' => 'Library Made Exercise',
        'user_id' => $user->id,
        'is_default' => false,
        'is_active' => true,
        'difficulety_klevel' => 'beginner',
    ]);

    $ids = array_column($modal->instance()->exercisePickerRows(), 'id');

    expect($ids)->toContain((int) $row->id);
});

it('rejects an invalid video url from the session modal and creates nothing', function (): void {
    ['modal' => $modal] = sessionCreateFlowModal();

    $modal->set('createData', sessionCreateFlowPayload(['name' => 'Bad Session Url', 'video_url' => 'not a url']))
        ->call('submitCreateExercise')
        ->assertHasErrors(['createData.video_url']);

    expect(Exercise::query()->where('name', 'Bad Session Url')->exists())->toBeFalse();
});
