<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\TherapistExerciseVisibility;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function assignGuardTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

/**
 * @return array{patient: mixed, case: Injury, session: WorkoutSession}
 */
function assignGuardFixture(User $user): array
{
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'injury_date' => now()->subMonths(2)->format('Y-m-d'),
        'title' => 'Assign Guard Case',
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subDay()->format('Y-m-d'),
    ]);

    return compact('patient', 'case', 'session');
}

function assignGuardExercise(string $name, bool $isDefault, bool $isActive = true, ?int $ownerUserId = null): Exercise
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

function assignGuardModal(array $fixture): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::test(SessionExerciseLogModal::class, [
        'patientId' => (int) $fixture['patient']->id,
        'caseId' => (int) $fixture['case']->id,
        'sessionId' => (int) $fixture['session']->id,
    ]);
}

function assignGuardPanel(array $fixture): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::test(CaseSessionPanel::class, [
        'patientId' => (int) $fixture['patient']->id,
        'caseId' => (int) $fixture['case']->id,
        'sessionId' => (int) $fixture['session']->id,
    ]);
}

it('assigns an active default exercise through the modal', function (): void {
    $user = assignGuardTherapist();
    $fixture = assignGuardFixture($user);
    $this->actingAs($user);
    $exercise = assignGuardExercise('Active Default', isDefault: true);

    assignGuardModal($fixture)
        ->set('exerciseForm_exercise_id', (int) $exercise->id)
        ->call('saveExercise')
        ->assertHasNoErrors();

    expect(SessionExercise::query()->where('session_id', $fixture['session']->id)->count())->toBe(1);
});

it('rejects a forged id for a default exercise the therapist deactivated', function (): void {
    $user = assignGuardTherapist();
    $fixture = assignGuardFixture($user);
    $this->actingAs($user);
    $exercise = assignGuardExercise('Hidden Default', isDefault: true);
    TherapistExerciseVisibility::query()->create([
        'therapist_user_id' => $user->id,
        'exercise_id' => $exercise->id,
        'is_visible' => false,
    ]);

    assignGuardModal($fixture)
        ->set('exerciseForm_exercise_id', (int) $exercise->id)
        ->call('saveExercise')
        ->assertHasErrors(['exerciseForm_exercise_id']);

    expect(SessionExercise::query()->where('session_id', $fixture['session']->id)->count())->toBe(0);
});

it('rejects a forged id for a default exercise hidden by the library mode', function (): void {
    $user = assignGuardTherapist();
    $fixture = assignGuardFixture($user);
    $this->actingAs($user);
    $exercise = assignGuardExercise('Library Off Default', isDefault: true);
    DB::table('therapist_profiles')->where('user_id', $user->id)->update(['default_library_enabled' => false]);

    assignGuardModal($fixture)
        ->set('exerciseForm_exercise_id', (int) $exercise->id)
        ->call('saveExercise')
        ->assertHasErrors(['exerciseForm_exercise_id']);

    expect(SessionExercise::query()->where('session_id', $fixture['session']->id)->count())->toBe(0);
});

it('rejects a forged id for another therapists private custom exercise', function (): void {
    $user = assignGuardTherapist();
    $other = assignGuardTherapist();
    $fixture = assignGuardFixture($user);
    $this->actingAs($user);
    $foreign = assignGuardExercise('Other Private Custom', isDefault: false, ownerUserId: (int) $other->id);

    assignGuardModal($fixture)
        ->set('exerciseForm_exercise_id', (int) $foreign->id)
        ->call('saveExercise')
        ->assertHasErrors(['exerciseForm_exercise_id']);

    expect(SessionExercise::query()->where('session_id', $fixture['session']->id)->count())->toBe(0);
});

it('rejects the therapists own inactive custom and an admin-deactivated default', function (): void {
    $user = assignGuardTherapist();
    $fixture = assignGuardFixture($user);
    $this->actingAs($user);
    $ownInactive = assignGuardExercise('Own Inactive Custom', isDefault: false, isActive: false, ownerUserId: (int) $user->id);
    $adminOff = assignGuardExercise('Admin Off Default', isDefault: true, isActive: false);
    // An override cannot resurrect an admin-deactivated default.
    TherapistExerciseVisibility::query()->create([
        'therapist_user_id' => $user->id,
        'exercise_id' => $adminOff->id,
        'is_visible' => true,
    ]);

    foreach ([$ownInactive, $adminOff] as $exercise) {
        assignGuardModal($fixture)
            ->set('exerciseForm_exercise_id', (int) $exercise->id)
            ->call('saveExercise')
            ->assertHasErrors(['exerciseForm_exercise_id']);
    }

    expect(SessionExercise::query()->where('session_id', $fixture['session']->id)->count())->toBe(0);
});

it('does not offer deactivated exercises in the assign picker', function (): void {
    $user = assignGuardTherapist();
    $other = assignGuardTherapist();
    $fixture = assignGuardFixture($user);
    $this->actingAs($user);
    assignGuardExercise('Picker Visible Default', isDefault: true);
    $hidden = assignGuardExercise('Picker Hidden Default', isDefault: true);
    assignGuardExercise('Picker Own Inactive', isDefault: false, isActive: false, ownerUserId: (int) $user->id);
    assignGuardExercise('Picker Other Custom', isDefault: false, ownerUserId: (int) $other->id);
    TherapistExerciseVisibility::query()->create([
        'therapist_user_id' => $user->id,
        'exercise_id' => $hidden->id,
        'is_visible' => false,
    ]);

    $modalNames = assignGuardModal($fixture)->instance()->availableExercisesForSelect()->pluck('name')->all();
    $panelNames = assignGuardPanel($fixture)->instance()->availableExercisesForSelect()->pluck('name')->all();

    foreach ([$modalNames, $panelNames] as $names) {
        expect($names)->toContain('Picker Visible Default')
            ->and($names)->not->toContain('Picker Hidden Default', 'Picker Own Inactive', 'Picker Other Custom');
    }
});

it('keeps an already-assigned exercise rendering and editable after it is deactivated', function (): void {
    $user = assignGuardTherapist();
    $fixture = assignGuardFixture($user);
    $this->actingAs($user);
    $exercise = assignGuardExercise('Assigned Then Hidden', isDefault: true);
    $row = SessionExercise::query()->create([
        'session_id' => $fixture['session']->id,
        'exercise_id' => $exercise->id,
        'sets' => 3,
        'reps' => 10,
    ]);
    TherapistExerciseVisibility::query()->create([
        'therapist_user_id' => $user->id,
        'exercise_id' => $exercise->id,
        'is_visible' => false,
    ]);

    $panel = assignGuardPanel($fixture)->assertSee('Assigned Then Hidden');

    $panel->call('editExercise', (int) $row->id)
        ->assertSet('exerciseEditForm_exercise_id', (int) $exercise->id)
        ->set('exerciseEditForm_sets', 5)
        ->call('updateExercise')
        ->assertHasNoErrors();

    expect((int) $row->fresh()->sets)->toBe(5)
        ->and((int) $row->fresh()->exercise_id)->toBe((int) $exercise->id);

    $keptOptions = $panel->instance()->availableExercisesForSelect((int) $exercise->id)->pluck('id')->all();
    expect($keptOptions)->toContain((int) $exercise->id);
});

it('rejects swapping an assigned row to a deactivated or foreign exercise', function (): void {
    $user = assignGuardTherapist();
    $other = assignGuardTherapist();
    $fixture = assignGuardFixture($user);
    $this->actingAs($user);
    $current = assignGuardExercise('Current Assigned', isDefault: true);
    $hidden = assignGuardExercise('Swap Target Hidden', isDefault: true);
    $foreign = assignGuardExercise('Swap Target Foreign', isDefault: false, ownerUserId: (int) $other->id);
    $row = SessionExercise::query()->create([
        'session_id' => $fixture['session']->id,
        'exercise_id' => $current->id,
    ]);
    TherapistExerciseVisibility::query()->create([
        'therapist_user_id' => $user->id,
        'exercise_id' => $hidden->id,
        'is_visible' => false,
    ]);

    foreach ([$hidden, $foreign] as $target) {
        assignGuardPanel($fixture)
            ->call('editExercise', (int) $row->id)
            ->set('exerciseEditForm_exercise_id', (int) $target->id)
            ->call('updateExercise')
            ->assertHasErrors(['exerciseEditForm_exercise_id']);
    }

    expect((int) $row->fresh()->exercise_id)->toBe((int) $current->id);
});
