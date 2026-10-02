<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExercisePickerFilterOptions;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function pickerFilterTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

/**
 * @return array{patient: mixed, case: Injury, session: WorkoutSession}
 */
function pickerFilterFixture(User $user): array
{
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'injury_date' => now()->subMonths(2)->format('Y-m-d'),
        'title' => 'Picker Filter Case',
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subDay()->format('Y-m-d'),
    ]);

    return compact('patient', 'case', 'session');
}

function pickerFilterExercise(
    string $name,
    ?string $bodyArea,
    ?string $muscle,
    bool $isDefault = true,
    ?int $ownerUserId = null,
): Exercise {
    return Exercise::query()->create([
        'name' => $name,
        'desc' => null,
        'instructions' => null,
        'target_munscle' => $muscle,
        'body_area' => $bodyArea,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $ownerUserId,
        'is_default' => $isDefault,
        'is_active' => true,
    ]);
}

function pickerFilterModal(array $fixture): Testable
{
    return Livewire::test(SessionExerciseLogModal::class, [
        'patientId' => (int) $fixture['patient']->id,
        'caseId' => (int) $fixture['case']->id,
        'sessionId' => (int) $fixture['session']->id,
    ]);
}

/**
 * @return list<string>
 */
function pickerFilterNames(Testable $component, string $search = '', string $bodyArea = '', string $muscle = ''): array
{
    return collect($component->instance()->searchSessionExerciseOptions($search, $bodyArea, $muscle))
        ->pluck('name')
        ->all();
}

it('narrows by body area within the therapist scope only', function (): void {
    $user = pickerFilterTherapist();
    $other = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    pickerFilterExercise('Glute Bridge', 'hip', 'gluteus_maximus');
    pickerFilterExercise('Own Hip Hinge', 'hip', 'hamstrings', isDefault: false, ownerUserId: (int) $user->id);
    pickerFilterExercise('Foreign Hip Secret', 'hip', 'gluteus_maximus', isDefault: false, ownerUserId: (int) $other->id);
    pickerFilterExercise('Wall Angels', 'shoulder', 'rhomboids');

    $names = pickerFilterNames(pickerFilterModal($fixture), bodyArea: 'hip');

    expect($names)->toBe(['Glute Bridge', 'Own Hip Hinge']);
});

it('combines the filters with the text search', function (): void {
    $user = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    pickerFilterExercise('Band Hip Lift', 'hip', 'gluteus_medius');
    pickerFilterExercise('Clamshell', 'hip', 'gluteus_medius');
    pickerFilterExercise('Band Pull Apart', 'shoulder', 'rhomboids');

    $component = pickerFilterModal($fixture);

    expect(pickerFilterNames($component, 'band', 'hip'))->toBe(['Band Hip Lift'])
        ->and(pickerFilterNames($component, 'band', '', 'rhomboids'))->toBe(['Band Pull Apart'])
        ->and(pickerFilterNames($component, '', 'hip', 'gluteus_medius'))->toBe(['Band Hip Lift', 'Clamshell']);
});

it('reaches an exercise beyond the unfiltered top 40', function (): void {
    $user = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    foreach (range(1, 40) as $i) {
        pickerFilterExercise(sprintf('A Filler %02d', $i), 'core', 'obliques');
    }
    pickerFilterExercise('Zz Ankle Circles', 'ankle', 'calves');

    $component = pickerFilterModal($fixture);

    expect(pickerFilterNames($component))->toHaveCount(40)
        ->not->toContain('Zz Ankle Circles')
        ->and(pickerFilterNames($component, '', 'ankle'))->toBe(['Zz Ankle Circles']);
});

it('excludes assigned exercises under a filter before the 40 cap', function (): void {
    $user = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    $assigned = pickerFilterExercise('A Assigned Hip', 'hip', 'gluteus_maximus');
    foreach (range(1, 40) as $i) {
        pickerFilterExercise(sprintf('B Hip %02d', $i), 'hip', 'gluteus_maximus');
    }
    SessionExercise::query()->create([
        'session_id' => $fixture['session']->id,
        'exercise_id' => $assigned->id,
        'sets' => 3,
        'reps' => 10,
    ]);

    $names = pickerFilterNames(pickerFilterModal($fixture), bodyArea: 'hip');

    // The assigned row no longer eats a slot of the cap.
    expect($names)->toHaveCount(40)
        ->not->toContain('A Assigned Hip')
        ->and($names[0])->toBe('B Hip 01')
        ->and($names[39])->toBe('B Hip 40');
});

it('matches case and whitespace variants as one option', function (): void {
    $user = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    pickerFilterExercise('Wall Angels', 'shoulder', 'rhomboids');
    pickerFilterExercise('Query Measure', ' Shoulder ', 'Rhomboids');
    pickerFilterExercise('Glute Bridge', 'hip', 'gluteus_maximus');

    $component = pickerFilterModal($fixture);
    $options = $component->instance()->exercisePickerFilterOptions->toArray();

    expect(collect($options['bodyAreas'])->where('label', 'Shoulder')->count())->toBe(1)
        ->and(collect($options['muscles'])->where('label', 'Rhomboids')->count())->toBe(1)
        ->and(pickerFilterNames($component, '', 'shoulder'))->toBe(['Query Measure', 'Wall Angels'])
        ->and(pickerFilterNames($component, '', '', 'rhomboids'))->toBe(['Query Measure', 'Wall Angels']);
});

it('offers Not specified only when blank rows exist and maps it to NULL', function (): void {
    $user = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    pickerFilterExercise('Glute Bridge', 'hip', 'gluteus_maximus');
    pickerFilterExercise('Wall Angels', 'shoulder', 'rhomboids');

    $without = pickerFilterModal($fixture)->instance()->exercisePickerFilterOptions->toArray();
    expect(collect($without['bodyAreas'])->pluck('value')->all())
        ->not->toContain(ExercisePickerFilterOptions::UNSPECIFIED);

    pickerFilterExercise('Untagged Stretch', null, null);
    pickerFilterExercise('Blank Area Raise', '  ', 'calves');

    $component = pickerFilterModal($fixture);
    $with = $component->instance()->exercisePickerFilterOptions->toArray();

    expect(collect($with['bodyAreas'])->last())->toBe(['value' => ExercisePickerFilterOptions::UNSPECIFIED, 'label' => 'Not specified'])
        ->and(pickerFilterNames($component, '', ExercisePickerFilterOptions::UNSPECIFIED))->toBe(['Blank Area Raise', 'Untagged Stretch'])
        ->and(pickerFilterNames($component, '', '', ExercisePickerFilterOptions::UNSPECIFIED))->toBe(['Untagged Stretch']);
});

it('treats a forged filter value as no filter instead of erroring', function (): void {
    $user = pickerFilterTherapist();
    $other = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    pickerFilterExercise('Glute Bridge', 'hip', 'gluteus_maximus');
    pickerFilterExercise('Wall Angels', 'shoulder', 'rhomboids');
    // A value that only exists in another therapist's private library.
    pickerFilterExercise('Foreign Jaw', 'jaw_tmj', 'masseter', isDefault: false, ownerUserId: (int) $other->id);

    $component = pickerFilterModal($fixture);

    expect(pickerFilterNames($component, '', "x' OR 1=1 --", 'nonsense'))->toBe(['Glute Bridge', 'Wall Angels'])
        ->and(pickerFilterNames($component, '', 'jaw_tmj'))->toBe(['Glute Bridge', 'Wall Angels']);

    $component->assertSet('exercisePickerBodyArea', '')
        ->assertSet('exercisePickerTargetMuscle', '')
        ->assertHasNoErrors();
});

it('drops a muscle that does not belong to the chosen body area', function (): void {
    $user = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    pickerFilterExercise('Glute Bridge', 'hip', 'gluteus_maximus');
    pickerFilterExercise('Wall Angels', 'shoulder', 'rhomboids');

    $component = pickerFilterModal($fixture);

    expect(pickerFilterNames($component, '', 'hip', 'rhomboids'))->toBe(['Glute Bridge']);
    $component->assertSet('exercisePickerBodyArea', 'hip')
        ->assertSet('exercisePickerTargetMuscle', '');
});

it('keeps the filters after a successful save and clears them on reset', function (): void {
    $user = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    $bridge = pickerFilterExercise('Glute Bridge', 'hip', 'gluteus_maximus');
    pickerFilterExercise('Clamshell', 'hip', 'gluteus_medius');
    pickerFilterExercise('Wall Angels', 'shoulder', 'rhomboids');

    $component = pickerFilterModal($fixture)
        ->call('searchSessionExerciseOptions', '', 'hip', 'gluteus_maximus')
        ->set('exerciseForm_exercise_id', (int) $bridge->id)
        ->call('saveExercise')
        ->assertHasNoErrors()
        ->assertSet('exercisePickerBodyArea', 'hip')
        ->assertSet('exercisePickerTargetMuscle', 'gluteus_maximus')
        ->call('resetExercisePickerFilters')
        ->assertSet('exercisePickerBodyArea', '')
        ->assertSet('exercisePickerTargetMuscle', '')
        ->assertSet('exercisePickerSearch', '');

    expect(collect($component->instance()->exercisePickerRows())->pluck('name')->all())
        ->toBe(['Clamshell', 'Wall Angels']);
});

it('labels each picker row with body area and muscle', function (): void {
    $user = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    pickerFilterExercise('Glute Bridge', 'lower_back', 'gluteus_maximus');
    pickerFilterExercise('Untagged Stretch', null, null);

    $rows = collect(pickerFilterModal($fixture)->instance()->searchSessionExerciseOptions())->keyBy('name');

    expect($rows['Glute Bridge']['meta'])->toBe('Lower Back · Gluteus Maximus')
        ->and($rows['Untagged Stretch']['meta'])->toBe('');
});

it('renders the filter chips inside the exercise dropdown, not as form fields', function (): void {
    $user = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    pickerFilterExercise('Glute Bridge', 'hip', 'gluteus_maximus');
    pickerFilterExercise('Wall Angels', 'shoulder', 'rhomboids');

    $html = pickerFilterModal($fixture)
        ->assertSeeHtml('aria-label="Filter by body area"')
        ->assertSeeHtml('aria-label="Filter by muscle"')
        ->assertDontSee('Find by')
        ->html();

    // Search box, then chips, then the list: all inside the dropdown panel.
    $panelAt = strpos($html, 'class="at-template-combobox__panel"');
    expect($panelAt)->not->toBeFalse()
        ->and(strpos($html, 'id="session-exercise-filter-body-area"'))->toBeGreaterThan($panelAt)
        ->and(strpos($html, 'id="session-exercise-listbox"'))->toBeGreaterThan(strpos($html, 'id="session-exercise-filter-muscle"'));
});

it('hides the filter chips when they could not narrow anything', function (): void {
    $user = pickerFilterTherapist();
    $fixture = pickerFilterFixture($user);
    $this->actingAs($user);

    pickerFilterExercise('Glute Bridge', 'hip', 'gluteus_maximus');
    pickerFilterExercise('Hip Thrust', 'hip', 'gluteus_maximus');

    pickerFilterModal($fixture)
        ->assertDontSeeHtml('id="session-exercise-filter-body-area"')
        ->assertSeeHtml('id="session-exercise-listbox"');
});
