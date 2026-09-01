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

it('allows physio therapists to create an exercise', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => 'Band Pull Apart',
            'desc' => 'Postural correction drill.',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'beginner',
            'instructions' => 'Control tempo.',
            'target_munscle' => 'rhomboids',
            'equipment_needed' => 'Resistance band',
            'is_active' => true,
        ])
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

it('allows physio therapists to create an inactive custom exercise', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => 'Archived Drill',
            'desc' => null,
            'body_area' => 'knee',
            'difficulety_klevel' => 'beginner',
            'instructions' => null,
            'target_munscle' => 'Not specified',
            'equipment_needed' => null,
            'is_active' => false,
        ]);

    $row = Exercise::query()->where('name', 'Archived Drill')->first();

    expect($row)->not->toBeNull()
        ->and((int) $row->user_id)->toBe((int) $user->getKey())
        ->and((bool) $row->is_default)->toBeFalse()
        ->and((bool) $row->is_active)->toBeFalse();
});

it('stores null metadata when selects are not specified', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => 'Unspecified meta',
            'desc' => null,
            'body_area' => 'Not specified',
            'difficulety_klevel' => 'Not specified',
            'instructions' => null,
            'target_munscle' => 'Not specified',
            'equipment_needed' => null,
            'is_active' => true,
        ]);

    $row = Exercise::query()->where('name', 'Unspecified Meta')->first();

    expect($row)->not->toBeNull()
        ->and($row->body_area)->toBeNull()
        ->and($row->difficulety_klevel)->toBeNull()
        ->and($row->desc)->toBeNull()
        ->and($row->instructions)->toBeNull();
});

it('does not create an exercise when validation fails', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => '',
            'desc' => 'Missing name',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'beginner',
        ]);

    expect(Exercise::query()->where('desc', 'Missing name')->exists())->toBeFalse();
});

it('does not create an exercise when name exceeds column length', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->call('createExercise', [
            'name' => str_repeat('a', 256),
            'desc' => 'x',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'beginner',
            'instructions' => null,
            'target_munscle' => null,
            'equipment_needed' => null,
        ]);

    expect(Exercise::query()->where('desc', 'x')->exists())->toBeFalse();
});

it('returns 404 from exercise details when default exercise is inactive for therapists', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create([
        'name' => 'Hidden Default',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => false,
    ]);

    $url = ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio');

    $this->actingAs($user)->get($url)->assertNotFound();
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

    $this->actingAs($user)->get($url)->assertOk()->assertSee('Detail View Target', false)->assertSee('Exercise overview', false)->assertSee('Description', false)->assertDontSee('exercise-details-edit-btn', false);
});

it('shows edit button on exercise details for therapist-owned custom exercises', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create([
        'name' => 'Editable Custom Detail',
        'desc' => 'd',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'hip',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $user->getKey(),
        'is_default' => false,
        'is_active' => true,
    ]);

    $url = ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio');

    $this->actingAs($user)->get($url)->assertOk()->assertSee('exercise-details-edit-btn', false)->assertSee('Edit', false);
});

it('does not show delete button when exercise is linked to session_exercise', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = User::factory()->patient()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Used In Session Row',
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
        'session_date' => '2026-05-10',
    ]);

    SessionExercise::query()->create([
        'session_id' => $session->getKey(),
        'exercise_id' => $exercise->getKey(),
    ]);

    $url = ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio');

    $this->actingAs($user)->get($url)->assertOk()->assertDontSee('exercise-details-delete-btn', false);
});

it('shows delete button on exercise details for deletable custom exercises', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create([
        'name' => 'Deletable Custom Detail',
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

    $url = ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio');

    $this->actingAs($user)->get($url)->assertOk()->assertSee('exercise-details-delete-btn', false);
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

it('rejects delete from exercise details when session_exercise rows exist', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = User::factory()->patient()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Blocked Delete',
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
        'session_date' => '2026-05-11',
    ]);

    SessionExercise::query()->create([
        'session_id' => $session->getKey(),
        'exercise_id' => $exercise->getKey(),
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['exercise' => (string) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->call('deleteExercise')
        ->assertReturned(fn (array $result): bool => ($result['ok'] ?? false) === false)
        ->assertNotified();

    expect(Exercise::query()->find($exercise->getKey()))->not->toBeNull();
});

it('redirects to exercises library after delete from details page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $exercise = Exercise::query()->create([
        'name' => 'Redirect After Delete',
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
        ->call('deleteExerciseAndRedirect')
        ->assertRedirect(Exercises::getUrl(panel: 'physio'))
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

it('returns 404 from exercise details when exercise does not exist', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $url = ExerciseDetails::getUrl(['exercise' => 999_999_999], panel: 'physio');

    $this->actingAs($user)->get($url)->assertNotFound();
});

it('forbids admins from opening physio exercise details', function (): void {
    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Admin blocked',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['exercise' => (int) $exercise->getKey()])
        ->test(ExerciseDetails::class)
        ->assertForbidden();
});

it('renders advanced library stats and filters on the exercises page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->assertSee('Matching filters')
        ->assertSee('Default library')
        ->assertSee('Library source')
        ->assertSee('Clear filters')
        ->assertSee('exercise-card--default-library')
        ->assertSee('exercise-tag--default-library');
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
    $response->assertJsonFragment(['name' => 'My Inactive Custom', 'is_default' => false, 'can_edit' => true, 'library_label' => 'inactive']);
    $response->assertJsonMissing(['name' => 'Default Inactive Hidden']);
    $response->assertJsonMissing(['name' => 'Other Therapist Custom']);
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

it('omits stats from the physio exercises JSON endpoint when filters are applied', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Exercise::query()->create([
        'name' => 'Knee drill',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    $response = $this->actingAs($user)->getJson(route('physio.api.exercises', [
        'body_area' => 'knee',
    ]));

    $response->assertOk();
    expect($response->json())->not->toHaveKey('stats');
});

it('omits stats from the physio exercises JSON endpoint on page two', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    foreach (range(1, 3) as $i) {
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
        'page' => 2,
        'per_page' => 2,
    ]));

    $response->assertOk();
    expect($response->json())->not->toHaveKey('stats');
});

it('includes stats when with_stats is requested alongside filters', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    Exercise::query()->create([
        'name' => 'Knee drill',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    $response = $this->actingAs($user)->getJson(route('physio.api.exercises', [
        'body_area' => 'knee',
        'with_stats' => 1,
    ]));

    $response->assertOk();
    $response->assertJsonStructure(['stats' => ['total', 'defaultLibrary', 'myCustom', 'myActive', 'myInactive']]);
    $response->assertJsonPath('stats.total', 1);
});

it('forbids the physio exercises JSON endpoint for admins', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->getJson(route('physio.api.exercises'))->assertForbidden();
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
        ->call('updateExercise', (int) $defaultExercise->getKey(), [
            'name' => 'Should Not Save',
            'desc' => 'x',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'beginner',
            'instructions' => null,
            'target_munscle' => null,
            'equipment_needed' => null,
        ])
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
        ->call('updateExercise', (int) $row->getKey(), [
            'name' => 'Updated Name',
            'desc' => 'Updated description',
            'body_area' => 'core',
            'difficulety_klevel' => 'advanced',
            'instructions' => 'Go slow.',
            'target_munscle' => 'rectus_abdominis',
            'equipment_needed' => 'Mat',
            'is_active' => false,
        ])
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

it('filters physio session usage rows by patient through the repository', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patientA = User::factory()->patient()->create(['first_name' => 'Alex', 'last_name' => 'One']);
    $patientB = User::factory()->patient()->create(['first_name' => 'Blake', 'last_name' => 'Two']);

    $exercise = Exercise::query()->create([
        'name' => 'Filtered Usage Exercise',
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

    foreach ([$patientA, $patientB] as $patient) {
        $injury = Injury::query()->create([
            'user_id' => $patient->getKey(),
            'therapist_id' => $user->getKey(),
        ]);

        $session = WorkoutSession::query()->create([
            'injury_id' => $injury->getKey(),
            'therapist_id' => $user->getKey(),
            'session_date' => '2026-05-04',
        ]);

        SessionExercise::query()->create([
            'session_id' => $session->getKey(),
            'exercise_id' => $exercise->getKey(),
        ]);
    }

    $this->actingAs($user);

    $this->getJson(route('physio.api.exercises.session-usage', [
        'exercise' => $exercise->getKey(),
        'patient_user_id' => $patientA->getKey(),
    ]))
        ->assertOk()
        ->assertJsonPath('stats.total', 1)
        ->assertJsonPath('rows.0.patient_user_id', (int) $patientA->getKey());
});

it('chains session usage filters so a later patient filter replaces stale results from an earlier one', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patientAlpha = User::factory()->patient()->create(['first_name' => 'ChainAlpha', 'last_name' => 'One']);
    $patientBeta = User::factory()->patient()->create(['first_name' => 'ChainBeta', 'last_name' => 'Two']);

    $exercise = Exercise::query()->create([
        'name' => 'Chained Physio Usage Exercise',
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

    foreach ([$patientAlpha, $patientBeta] as $patient) {
        $injury = Injury::query()->create([
            'user_id' => $patient->getKey(),
            'therapist_id' => $user->getKey(),
        ]);

        $session = WorkoutSession::query()->create([
            'injury_id' => $injury->getKey(),
            'therapist_id' => $user->getKey(),
            'session_date' => '2026-05-06',
        ]);

        SessionExercise::query()->create([
            'session_id' => $session->getKey(),
            'exercise_id' => $exercise->getKey(),
        ]);
    }

    $this->actingAs($user);

    $this->getJson(route('physio.api.exercises.session-usage', [
        'exercise' => $exercise->getKey(),
        'patient_user_id' => $patientAlpha->getKey(),
    ]))
        ->assertOk()
        ->assertJsonPath('stats.total', 1)
        ->assertJsonPath('rows.0.patient_user_id', (int) $patientAlpha->getKey());

    $this->getJson(route('physio.api.exercises.session-usage', [
        'exercise' => $exercise->getKey(),
        'patient_user_id' => $patientBeta->getKey(),
    ]))
        ->assertOk()
        ->assertJsonPath('stats.total', 1)
        ->assertJsonPath('rows.0.patient_user_id', (int) $patientBeta->getKey());

    $this->getJson(route('physio.api.exercises.session-usage', [
        'exercise' => $exercise->getKey(),
        'patient_user_id' => $patientAlpha->getKey(),
        'search' => 'ChainBeta',
    ]))
        ->assertOk()
        ->assertJsonPath('stats.total', 0)
        ->assertJsonPath('rows', []);
});
