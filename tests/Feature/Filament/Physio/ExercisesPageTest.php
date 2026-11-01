<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\ExerciseDetails;
use App\Filament\Physio\Pages\Exercises;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

/**
 * Minimal PNG (1x1) so mime sniffing works without GD jpeg/webp extensions.
 */
function fakePhysioCreateExercisePng(string $name = 'pose.png'): \Illuminate\Http\Testing\File
{
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true,
    );

    return TemporaryUploadedFile::fake()->createWithContent($name, (string) $png, 'image/png');
}

beforeEach(function (): void {
    config(['theralink.react_preview' => false]);
});

it('allows physio therapists to create an exercise', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->set('createData', [
            'name' => 'Band Pull Apart',
            'desc' => 'Postural correction drill.',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'beginner',
            'instructions' => 'Control tempo.',
            'video_url' => '',
            'target_munscle' => 'rhomboids',
            'equipment_needed' => 'Resistance band',
            'is_active' => true,
        ])
        ->call('submitCreateExercise')
        ->assertNotified();

    $row = Exercise::query()->where('name', 'Band Pull Apart')->first();

    expect($row)->not->toBeNull()
        ->and($row->body_area)->toBe('shoulder')
        ->and($row->target_munscle)->toBe('rhomboids')
        ->and($row->equipment_needed)->toBe('Resistance band')
        ->and($row->desc)->toBe('Postural correction drill.')
        ->and($row->instructions)->toBe('Control tempo.')
        ->and((int) $row->user_id)->toBe((int) $user->getKey())
        ->and((bool) $row->is_default)->toBeFalse()
        ->and((bool) $row->is_active)->toBeTrue();
});

it('uploads attachments when creating an exercise from the library modal', function (): void {
    Storage::fake('local');
    Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'max_storage' => 100,
        'storage_used_bytes' => 0,
    ]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->set('createData', [
            'name' => 'Create With Attachment',
            'desc' => 'Has image',
            'instructions' => '',
            'video_url' => '',
            'target_munscle' => 'Not specified',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => '',
            'is_active' => true,
        ])
        ->set('createDocuments', [fakePhysioCreateExercisePng('create-pose.png')])
        ->call('submitCreateExercise')
        ->assertHasNoErrors()
        ->assertNotified()
        ->assertDispatched('close-create-exercise-modal');

    $row = Exercise::query()->where('name', 'Create With Attachment')->first();
    expect($row)->not->toBeNull();

    $document = ExerciseDocument::query()->where('exercise_id', $row->getKey())->first();
    expect($document)->not->toBeNull()
        ->and($document->category)->toBe('image')
        ->and($document->file_name)->toBe('create-pose.png')
        ->and($document->file_path)->toStartWith('exercises/'.$user->getKey().'/'.$row->getKey().'/');

    Storage::disk('r2')->assertExists((string) $document->file_path);
});

it('does not create an exercise when validation fails', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->set('createData', [
            'name' => '',
            'desc' => 'Missing name',
            'instructions' => '',
            'video_url' => '',
            'body_area' => 'shoulder',
            'target_munscle' => 'Not specified',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => '',
            'is_active' => true,
        ])
        ->call('submitCreateExercise')
        ->assertHasErrors(['createData.name']);

    expect(Exercise::query()->where('desc', 'Missing name')->exists())->toBeFalse();
});

it('allows physio therapists to open exercise details for a valid exercise', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create([
        'name' => 'Detail View Target',
        'desc' => 'd',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    $url = ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio');

    $this->actingAs($user)->get($url)->assertOk()->assertSee('Detail View Target', false)->assertSee('Exercise overview', false)->assertSee('Description', false);
});

it('updates an exercise from the exercise details page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create([
        'name' => 'Before Detail Edit',
        'desc' => 'old',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->call('updateExercise', [
            'name' => 'After Detail Edit',
            'desc' => 'new',
            'body_area' => 'core',
            'difficulety_klevel' => 'advanced',
            'instructions' => 'Updated.',
            'target_munscle' => 'rectus_abdominis',
            'equipment_needed' => 'Mat',
            'is_active' => false,
        ]);

    $exercise->refresh();

    expect($exercise->name)->toBe('After Detail Edit')
        ->and($exercise->desc)->toBe('new')
        ->and((bool) $exercise->is_active)->toBeFalse();
});

it('deletes an exercise from the exercise details page when allowed', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create([
        'name' => 'Gone From Physio Details',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->call('deleteExercise')
        ->assertReturned(fn (array $result): bool => ($result['ok'] ?? false) === true && ($result['redirect'] ?? '') !== '')
        ->assertNotified();

    expect(Exercise::query()->find($exercise->getKey()))->toBeNull();
});

it('forbids physio therapists from deleting default library exercises', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create([
        'name' => 'Locked Default Delete',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->call('deleteExercise')
        ->assertForbidden();
});

it('forbids non-physio panel users from opening the Exercises page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Exercises::class)->assertForbidden();
});

it('returns only active default stock and this therapist custom exercises as JSON', function (): void {
    $user = User::factory()->therapist()->create();
    $otherTherapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Exercise::query()->create([
        'name' => 'Default Active Stock',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'lower_back',
        'difficulety_klevel' => 'advanced',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    Exercise::query()->create([
        'name' => 'Default Inactive Hidden',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'lower_back',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => false,
    ]);

    Exercise::query()->create([
        'name' => 'My Inactive Custom',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'hip',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => false,
    ]);

    Exercise::query()->create([
        'name' => 'Other Therapist Custom',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'intermediate',
        'equipment_needed' => null,
        'user_id' => $otherTherapist->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $response = $this->actingAs($user)->getJson(route('physio.api.exercises'));

    $response->assertOk();
    $response->assertJsonPath('meta.current_page', 1);
    $response->assertJsonPath('meta.has_more', false);
    $response->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total', 'has_more'], 'stats']);
    $response->assertJsonFragment(['name' => 'Default Active Stock', 'is_default' => true, 'can_edit' => false]);
    // Status defaults to active only, so the inactive custom needs active_status=all.
    $response->assertJsonMissing(['name' => 'My Inactive Custom']);
    $response->assertJsonMissing(['name' => 'Default Inactive Hidden']);
    $response->assertJsonMissing(['name' => 'Other Therapist Custom']);

    $all = $this->actingAs($user)->getJson(route('physio.api.exercises', ['active_status' => 'all']));

    $all->assertOk();
    $all->assertJsonFragment(['name' => 'My Inactive Custom', 'is_default' => false, 'can_edit' => true, 'library_label' => 'inactive']);
    $all->assertJsonMissing(['name' => 'Default Inactive Hidden']);
    $all->assertJsonMissing(['name' => 'Other Therapist Custom']);
});

it('paginates the physio exercises JSON endpoint', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    foreach (range(1, 5) as $i) {
        Exercise::query()->create([
            'name' => sprintf('Paged Stock %02d', $i),
            'desc' => null,
            'instructions' => null,
            'target_munscle' => null,
            'body_area' => 'knee',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    $response = $this->actingAs($user)->getJson(route('physio.api.exercises', [
        'page' => 1,
        'per_page' => 2,
    ]));

    $response->assertOk();
    $response->assertJsonPath('meta.per_page', 2);
    $response->assertJsonPath('meta.total', 5);
    $response->assertJsonPath('meta.has_more', true);
    expect($response->json('data'))->toHaveCount(2);
});

it('forbids physio therapists from updating default library exercises', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $defaultExercise = Exercise::query()->create([
        'name' => 'Locked Default',
        'desc' => 'x',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $defaultExercise->getKey())
        ->assertForbidden();

    expect($defaultExercise->fresh()?->name)->toBe('Locked Default');
});

it('allows physio therapists to update their own custom exercises', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $row = Exercise::query()->create([
        'name' => 'Old Name',
        'desc' => 'Old description',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $row->getKey())
        ->set('editData', [
            'name' => 'Updated Name',
            'desc' => 'Updated description',
            'body_area' => 'core',
            'difficulety_klevel' => 'advanced',
            'instructions' => 'Go slow.',
            'video_url' => '',
            'target_munscle' => 'rectus_abdominis',
            'equipment_needed' => 'Mat',
            'is_active' => false,
        ])
        ->call('saveEditExercise')
        ->assertNotified();

    $row->refresh();

    expect($row->name)->toBe('Updated Name')
        ->and($row->desc)->toBe('Updated description')
        ->and($row->body_area)->toBe('core')
        ->and($row->difficulety_klevel)->toBe('advanced')
        ->and($row->target_munscle)->toBe('rectus_abdominis')
        ->and($row->equipment_needed)->toBe('Mat')
        ->and($row->instructions)->toBe('Go slow.')
        ->and((bool) $row->is_active)->toBeFalse()
        ->and((bool) $row->is_default)->toBeFalse();
});

it('loads session usage rows on exercise details for the logged-in therapist injuries', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = User::factory()->patient()->create([
        'first_name' => 'Sam',
        'middle_name' => null,
        'last_name' => 'Patient',
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Usage Detail Exercise',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $injury = Injury::query()->create([
        'user_id' => $patient->getKey(),
        'therapist_id' => $user->getKey(),
    ]);

    $session = WorkoutSession::query()->create([
        'injury_id' => $injury->getKey(),
        'therapist_id' => $user->getKey(),
        'session_date' => '2026-05-01',
    ]);

    $sessionExercise = SessionExercise::query()->create([
        'session_id' => $session->getKey(),
        'exercise_id' => $exercise->getKey(),
        'sets' => 3,
        'reps' => 10,
        'weight' => 12.5,
    ]);

    $this->actingAs($user);

    $response = $this->getJson(route('physio.api.exercises.session-usage', ['exercise' => $exercise->getKey()]))
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('rows.0.session_exercise_id', (int) $sessionExercise->getKey())
        ->assertJsonPath('rows.0.patient_user_id', (int) $patient->getKey());

    expect((string) $response->json('rows.0.patient_name'))->toContain('Sam');

    $url = ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio');

    $this->get($url)
        ->assertOk()
        ->assertSee('physio-session-usage-heading', false)
        ->assertSee('Session usage', false);
});

it('does not include session usage from other therapists injuries on exercise details', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $otherTherapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $otherTherapist->id]);
    $patient = User::factory()->patient()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Shared Usage Exercise',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'hip',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $ownInjury = Injury::query()->create([
        'user_id' => $patient->getKey(),
        'therapist_id' => $user->getKey(),
    ]);

    $otherInjury = Injury::query()->create([
        'user_id' => $patient->getKey(),
        'therapist_id' => $otherTherapist->getKey(),
    ]);

    $ownSession = WorkoutSession::query()->create([
        'injury_id' => $ownInjury->getKey(),
        'therapist_id' => $user->getKey(),
        'session_date' => '2026-05-02',
    ]);

    $otherSession = WorkoutSession::query()->create([
        'injury_id' => $otherInjury->getKey(),
        'therapist_id' => $otherTherapist->getKey(),
        'session_date' => '2026-05-03',
    ]);

    SessionExercise::query()->create([
        'session_id' => $ownSession->getKey(),
        'exercise_id' => $exercise->getKey(),
    ]);

    SessionExercise::query()->create([
        'session_id' => $otherSession->getKey(),
        'exercise_id' => $exercise->getKey(),
    ]);

    $this->actingAs($user);

    $this->getJson(route('physio.api.exercises.session-usage', ['exercise' => $exercise->getKey()]))
        ->assertOk()
        ->assertJsonPath('stats.total', 1);
});

it('seeds exercise library stats into the page for Alpine', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $component = Livewire::test(Exercises::class);

    expect($component->get('libraryStats'))
        ->toBeArray()
        ->toHaveKeys(['total', 'active', 'defaultLibrary', 'defaultActive', 'myCustom', 'myActive', 'myInactive'])
        ->not->toHaveKey('pinnedCount');

    $component
        ->assertSee('formatCount(libraryStats.total)', false)
        ->assertSee('createExerciseDraftRestored', false)
        ->assertSee('physioExercisesPage', false);
});

it('toggles pin on an owned custom exercise from the manage page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create([
        'name' => 'Toggle Pin Own',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $user->id,
        'is_active' => true,
        'is_default' => false,
    ]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('togglePin', (int) $exercise->getKey())
        ->assertDispatched('exercise-pin-toggled', pinnedCount: 1);

    expect(\App\Domains\Exercises\Support\ExercisePinOrder::isPinned((int) $user->id, (int) $exercise->getKey()))->toBeTrue();

    Livewire::test(Exercises::class)
        ->call('togglePin', (int) $exercise->getKey())
        ->assertDispatched('exercise-pin-toggled', pinnedCount: 0);

    expect(\App\Domains\Exercises\Support\ExercisePinOrder::isPinned((int) $user->id, (int) $exercise->getKey()))->toBeFalse();
});

it('rejects pinning a default exercise from the manage page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $default = Exercise::query()->create([
        'name' => 'Default No Pin',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('togglePin', (int) $default->getKey())
        ->assertForbidden();
});

function physioWithVideoExercise(array $overrides = []): array
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create(array_merge([
        'name' => 'Video Exercise',
        'desc' => 'Original description',
        'instructions' => 'Step one. Step two.',
        'video_url' => 'https://example.com/original',
        'target_munscle' => 'rectus_abdominis',
        'body_area' => 'core',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => 'Mat',
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ], $overrides));

    return [$user, $exercise];
}

it('prefills every field, including the video url, when the library edit modal opens', function (): void {
    [$user, $exercise] = physioWithVideoExercise();
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->getKey())
        ->assertSet('editingExerciseId', (int) $exercise->getKey())
        ->assertSet('editData.name', 'Video Exercise')
        ->assertSet('editData.desc', 'Original description')
        ->assertSet('editData.instructions', 'Step one. Step two.')
        ->assertSet('editData.video_url', 'https://example.com/original')
        ->assertSet('editData.target_munscle', 'rectus_abdominis')
        ->assertSet('editData.body_area', 'core')
        ->assertSet('editData.difficulety_klevel', 'beginner')
        ->assertSet('editData.equipment_needed', 'Mat')
        ->assertSet('editData.is_active', true);
});

it('keeps the video url when a library edit only changes the description', function (): void {
    [$user, $exercise] = physioWithVideoExercise();
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->getKey())
        ->set('editData.desc', 'Changed description')
        ->call('saveEditExercise')
        ->assertNotified();

    $exercise->refresh();

    expect($exercise->desc)->toBe('Changed description')
        ->and($exercise->video_url)->toBe('https://example.com/original')
        ->and($exercise->instructions)->toBe('Step one. Step two.')
        ->and($exercise->body_area)->toBe('core')
        ->and($exercise->target_munscle)->toBe('rectus_abdominis')
        ->and($exercise->equipment_needed)->toBe('Mat');
});

it('clears the video url when the library edit empties it', function (): void {
    [$user, $exercise] = physioWithVideoExercise();
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->getKey())
        ->set('editData.video_url', '')
        ->call('saveEditExercise');

    expect($exercise->fresh()->video_url)->toBeNull();
});

it('rejects an invalid video url on library edit and keeps the stored one', function (): void {
    [$user, $exercise] = physioWithVideoExercise();
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->getKey())
        ->set('editData.video_url', 'not a url')
        ->call('saveEditExercise');

    expect($exercise->fresh()->video_url)->toBe('https://example.com/original');
});

it('does not let a therapist open another therapists exercise for editing', function (): void {
    [, $exercise] = physioWithVideoExercise();
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $this->actingAs($other);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->getKey())
        ->assertForbidden();
});

it('creates an exercise from the library with a video url and every field', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->set('createData', [
            'name' => 'Library Video Create',
            'desc' => 'Desc',
            'instructions' => 'Do it',
            'video_url' => 'https://example.com/watch?v=1',
            'target_munscle' => 'Not specified',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => 'Band',
            'is_active' => true,
        ])
        ->call('submitCreateExercise')
        ->assertHasNoErrors();

    $row = Exercise::query()->where('name', 'Library Video Create')->firstOrFail();

    expect($row->video_url)->toBe('https://example.com/watch?v=1')
        ->and($row->desc)->toBe('Desc')
        ->and($row->instructions)->toBe('Do it')
        ->and($row->body_area)->toBe('shoulder')
        ->and($row->equipment_needed)->toBe('Band')
        ->and((int) $row->user_id)->toBe((int) $user->getKey())
        ->and((bool) $row->is_default)->toBeFalse();
});

it('rejects an invalid video url when creating from the library', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->set('createData', [
            'name' => 'Bad Url Create',
            'desc' => '',
            'instructions' => '',
            'video_url' => 'javascript:alert(1)',
            'target_munscle' => 'Not specified',
            'body_area' => 'Not specified',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => '',
            'is_active' => true,
        ])
        ->call('submitCreateExercise')
        ->assertHasErrors(['createData.video_url']);

    expect(Exercise::query()->where('name', 'Bad Url Create')->exists())->toBeFalse();
});

it('keeps the video url when the details page edit saves', function (): void {
    [$user, $exercise] = physioWithVideoExercise();
    $this->actingAs($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->assertSet('editData.video_url', 'https://example.com/original')
        ->set('editData.desc', 'Edited on details page')
        ->call('updateExerciseFromForm');

    $exercise->refresh();

    expect($exercise->desc)->toBe('Edited on details page')
        ->and($exercise->video_url)->toBe('https://example.com/original');
});

dataset('legacyChoiceFields', [
    'body_area' => ['body_area', 'thoracic', 'knee'],
    'body_area casing' => ['body_area', 'Shoulder', 'shoulder'],
    'target_munscle' => ['target_munscle', 'shoulders', 'quadriceps'],
    'difficulety_klevel' => ['difficulety_klevel', 'novice', 'advanced'],
]);

it('keeps a legacy select value through a description-only save from the library edit', function (string $column, string $legacy): void {
    [$user, $exercise] = physioWithVideoExercise([$column => $legacy]);
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->getKey())
        ->assertSet("editData.{$column}", $legacy)
        ->assertSet("editLegacy.{$column}", $legacy)
        ->set('editData.desc', 'Only the description changed')
        ->call('saveEditExercise');

    $exercise->refresh();

    expect($exercise->desc)->toBe('Only the description changed')
        ->and($exercise->getAttribute($column))->toBe($legacy);
})->with('legacyChoiceFields');

it('keeps a legacy select value through a description-only save from the details edit', function (string $column, string $legacy): void {
    [$user, $exercise] = physioWithVideoExercise([$column => $legacy]);
    $this->actingAs($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->assertSet("editData.{$column}", $legacy)
        ->assertSee('value="'.$legacy.'"', false)
        ->set('editData.desc', 'Only the description changed')
        ->call('updateExerciseFromForm')
        ->assertHasNoErrors();

    $exercise->refresh();

    expect($exercise->desc)->toBe('Only the description changed')
        ->and($exercise->getAttribute($column))->toBe($legacy);
})->with('legacyChoiceFields');

it('lets a legacy value be changed to a catalog value from the library edit', function (string $column, string $legacy, string $catalog): void {
    [$user, $exercise] = physioWithVideoExercise([$column => $legacy]);
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->getKey())
        ->set("editData.{$column}", $catalog)
        ->call('saveEditExercise');

    expect($exercise->fresh()->getAttribute($column))->toBe($catalog);
})->with('legacyChoiceFields');

it('lets a legacy value be changed to a catalog value from the details edit', function (string $column, string $legacy, string $catalog): void {
    [$user, $exercise] = physioWithVideoExercise([$column => $legacy]);
    $this->actingAs($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->set("editData.{$column}", $catalog)
        ->call('updateExerciseFromForm')
        ->assertHasNoErrors();

    expect($exercise->fresh()->getAttribute($column))->toBe($catalog);
})->with('legacyChoiceFields');

it('lets a legacy value be cleared from the library and details edits', function (string $column, string $legacy): void {
    [$user, $exercise] = physioWithVideoExercise([$column => $legacy]);
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->getKey())
        ->set("editData.{$column}", 'Not specified')
        ->call('saveEditExercise');

    expect($exercise->fresh()->getAttribute($column))->toBeNull();

    $exercise->update([$column => $legacy]);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->set("editData.{$column}", 'Not specified')
        ->call('updateExerciseFromForm');

    expect($exercise->fresh()->getAttribute($column))->toBeNull();
})->with('legacyChoiceFields');

it('rejects an off-catalog value that differs from the stored one', function (string $column, string $legacy): void {
    [$user, $exercise] = physioWithVideoExercise([$column => $legacy]);
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->getKey())
        ->set("editData.{$column}", 'something-else-off-catalog')
        ->call('saveEditExercise');

    expect($exercise->fresh()->getAttribute($column))->toBe($legacy);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->set("editData.{$column}", 'something-else-off-catalog')
        ->call('updateExerciseFromForm')
        ->assertHasErrors(["editData.{$column}"]);

    expect($exercise->fresh()->getAttribute($column))->toBe($legacy);
})->with('legacyChoiceFields');

it('rejects an off-catalog value on an exercise whose stored value is in the catalog', function (): void {
    [$user, $exercise] = physioWithVideoExercise();
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('openEditExercise', (int) $exercise->getKey())
        ->assertSet('editLegacy', [])
        ->set('editData.body_area', 'thoracic')
        ->call('saveEditExercise');

    expect($exercise->fresh()->body_area)->toBe('core');
});

it('keeps create catalog-only so a legacy value cannot be created', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->set('createData', [
            'name' => 'Legacy Create Attempt',
            'desc' => '',
            'instructions' => '',
            'video_url' => '',
            'target_munscle' => 'Not specified',
            'body_area' => 'thoracic',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => '',
            'is_active' => true,
        ])
        ->call('submitCreateExercise')
        ->assertHasErrors(['createData.body_area']);

    expect(Exercise::query()->where('name', 'Legacy Create Attempt')->exists())->toBeFalse();
});
