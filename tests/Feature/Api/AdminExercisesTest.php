<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
    AdminExerciseLibraryStatsCache::forget();
});

it('lists exercises for an admin and hides numeric ids', function (): void {
    $admin = User::factory()->admin()->create();
    $exercise = Exercise::query()->create([
        'user_id' => $admin->id,
        'name' => 'Bridge',
        'is_default' => true,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/exercises')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Bridge')
        ->assertJsonPath('stats.total', 1);

    expect($response->json('data.0.id'))->toBeString()
        ->and(EncryptedId::decode($response->json('data.0.id')))->toBe((int) $exercise->id)
        ->and($response->json('data.0'))->not->toHaveKey('user_id');
});

it('answers the library list in its documented shape', function (): void {
    $admin = User::factory()->admin()->create();
    Exercise::query()->create(['user_id' => $admin->id, 'name' => 'Shape row', 'is_default' => true, 'is_active' => true]);

    $this->actingAs($admin)
        ->getJson('/api/admin/exercises?active_status=active&default_filter=default')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'name', 'is_active', 'is_default', 'body_area', 'target_munscle', 'difficulety_klevel', 'equipment_needed', 'images_count', 'cover_url', 'can_delete']],
            'meta' => ['total', 'per_page', 'current_page', 'has_more'],
            'stats' => ['total', 'active', 'inactive', 'default_library', 'with_images', 'without_images'],
            'filterOptions' => ['body_areas', 'difficulties', 'target_muscles'],
        ])
        ->assertJsonMissingPath('data.0.session_exercise_count');
});

it('labels the classification on the list rows and the filter options', function (): void {
    $admin = User::factory()->admin()->create();
    Exercise::query()->create(['user_id' => $admin->id, 'name' => 'Labelled', 'is_default' => true, 'is_active' => true, 'body_area' => 'upper_back', 'difficulety_klevel' => 'beginner', 'target_munscle' => 'rhomboids']);

    $response = $this->actingAs($admin)->getJson('/api/admin/exercises')->assertOk()
        ->assertJsonPath('data.0.body_area', 'upper_back')
        ->assertJsonPath('data.0.body_area_label', 'Upper Back');

    expect($response->json('data.0.difficulty_label'))->toBeString()
        ->and($response->json('data.0.target_muscle_label'))->toBeString()
        ->and($response->json('filterOptions.body_areas'))->toContain(['value' => 'upper_back', 'label' => 'Upper Back']);
});

it('rejects an unknown list filter on its field', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/exercises?active_status=maybe')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['active_status']);
});

it('answers the form options', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/exercises/options')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'therapists',
            'body_areas' => [['value', 'label']],
            'difficulties' => [['value', 'label']],
            'target_muscles' => [['value', 'label']],
            'not_specified',
        ]])
        ->assertJsonPath('data.not_specified', 'Not specified');

    $ids = collect($response->json('data.therapists'))->pluck('id')->map(fn (string $id): int => EncryptedId::decode($id));
    expect($ids)->toContain((int) $therapist->id)
        ->and($response->json('data.body_areas'))->toContain(['value' => 'upper_back', 'label' => 'Upper Back'])
        ->and($response->json('data.body_areas'))->toContain(['value' => 'jaw_tmj', 'label' => 'Jaw / TMJ']);
});

it('keeps a stored off-catalog choice selectable under its own text', function (): void {
    $admin = User::factory()->admin()->create();
    $exercise = Exercise::query()->create([
        'user_id' => $admin->id,
        'name' => 'Legacy area',
        'body_area' => 'Desk corner',
        'is_default' => true,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/exercises/'.rawurlencode(EncryptedId::encode((int) $exercise->id)))
        ->assertOk()
        ->assertJsonPath('data.edit.body_area', 'Desk corner');

    expect($response->json('data.options.body_areas'))->toContain(['value' => 'Desk corner', 'label' => 'Desk corner'])
        ->and($response->json('data.options.target_muscles'))->not->toContain(['value' => 'Desk corner', 'label' => 'Desk corner']);
});

it('refuses the exercise library to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();
    $exercise = Exercise::query()->create(['user_id' => $therapist->id, 'name' => 'Not yours', 'is_default' => false, 'is_active' => true]);
    $id = rawurlencode(EncryptedId::encode((int) $exercise->id));

    $this->actingAs($therapist)->getJson('/api/admin/exercises')->assertForbidden();
    $this->getJson('/api/admin/exercises/options')->assertForbidden();
    $this->getJson('/api/admin/exercises/'.$id)->assertForbidden();
    $this->getJson('/api/admin/exercises/'.$id.'/usage')->assertForbidden();
    $this->getJson('/api/admin/exercise-library-import')->assertForbidden();
});

it('creates updates and deletes an exercise', function (): void {
    $admin = User::factory()->admin()->create();
    $fields = [
        'name' => 'Admin Bridge',
        'desc' => '',
        'instructions' => "1. Lie back.\n2. Lift.",
        'video_url' => '',
        'target_munscle' => 'Not specified',
        'body_area' => 'Not specified',
        'difficulety_klevel' => 'Not specified',
        'equipment_needed' => '',
        'creater_type' => 'me',
        'is_active' => true,
    ];

    $created = $this->actingAs($admin)
        ->postJson('/api/admin/exercises', $fields)
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id']]);
    $id = EncryptedId::decode((string) $created->json('data.id'));
    expect(Exercise::query()->whereKey($id)->value('is_default'))->toBeTrue();

    $this->putJson('/api/admin/exercises/'.rawurlencode((string) $created->json('data.id')), [...$fields, 'name' => 'Renamed Bridge'])
        ->assertOk()
        ->assertJsonPath('data.updated', true);
    expect(Exercise::query()->whereKey($id)->value('name'))->toBe('Renamed Bridge');

    $this->getJson('/api/admin/exercises/'.rawurlencode((string) $created->json('data.id')))
        ->assertOk()
        ->assertJsonPath('data.instruction_steps', ['Lie back.', 'Lift.']);

    $this->deleteJson('/api/admin/exercises/'.rawurlencode((string) $created->json('data.id')))
        ->assertOk()
        ->assertJsonPath('data.deleted', true);
    expect(Exercise::query()->whereKey($id)->exists())->toBeFalse();
});

it('requires a therapist when the creater is a therapist', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/exercises', ['name' => 'Owned', 'creater_type' => 'therapist', 'creater_therapist_id' => '', 'is_active' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['creater_therapist_user_id']);
});

it('answers session usage with the therapist filter only', function (): void {
    $admin = User::factory()->admin()->create();
    $exercise = Exercise::query()->create(['user_id' => $admin->id, 'name' => 'Usage row', 'is_default' => true, 'is_active' => true]);

    $this->actingAs($admin)
        ->getJson('/api/admin/exercises/'.rawurlencode(EncryptedId::encode((int) $exercise->id)).'/usage')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'rows',
                'pagination' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to', 'capped', 'full_total'],
                'stats' => ['total', 'unique_sessions', 'unique_patients'],
                'therapist_filter_options',
            ],
        ])
        ->assertJsonMissingPath('data.patient_filter_options');
});

it('labels the wipe filters of the library import page', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->getJson('/api/admin/exercise-library-import')->assertOk();

    expect($response->json('data.body_areas'))->toContain(['value' => 'upper_back', 'label' => 'Upper Back'])
        ->and($response->json('data.target_muscles.0'))->toHaveKeys(['value', 'label']);
});

it('answers the details with labels, the exercise number and formatted audit dates', function (): void {
    $admin = User::factory()->admin()->create();
    $exercise = Exercise::query()->create(['user_id' => $admin->id, 'name' => 'Detailed', 'is_default' => true, 'is_active' => true, 'body_area' => 'upper_back']);

    $this->actingAs($admin)
        ->getJson('/api/admin/exercises/'.rawurlencode(EncryptedId::encode((int) $exercise->id)))
        ->assertOk()
        ->assertJsonPath('data.body_area_label', 'Upper Back')
        ->assertJsonPath('data.exercise_number', (int) $exercise->id)
        ->assertJsonPath('data.created_at_label', $exercise->created_at?->format('M j, Y · H:i'));
});

it('answers the library import page in its documented shape', function (): void {
    $admin = User::factory()->admin()->create();
    Exercise::query()->create(['user_id' => $admin->id, 'name' => 'Pickable', 'is_default' => true, 'is_active' => true]);

    $this->actingAs($admin)
        ->getJson('/api/admin/exercise-library-import?q=Pick')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'progress' => ['active', 'percent', 'processed', 'total', 'label', 'kind'],
                'body_areas',
                'target_muscles',
                'exercises' => [['id', 'name']],
            ],
        ])
        ->assertJsonPath('data.progress.active', false);
});

it('deletes an exercise by name and rejects a missing choice', function (): void {
    $admin = User::factory()->admin()->create();
    $exercise = Exercise::query()->create(['user_id' => $admin->id, 'name' => 'Doomed', 'is_default' => true, 'is_active' => true]);

    $this->actingAs($admin)
        ->deleteJson('/api/admin/exercise-library-import/exercises', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['exercise_id']);

    $this->deleteJson('/api/admin/exercise-library-import/exercises', ['exercise_id' => EncryptedId::encode((int) $exercise->id)])
        ->assertOk()
        ->assertJsonPath('data.deleted', true)
        ->assertJsonPath('data.name', 'Doomed');
    expect(Exercise::query()->whereKey($exercise->id)->exists())->toBeFalse();
});

it('shows an exercise', function (): void {
    $admin = User::factory()->admin()->create();
    $exercise = Exercise::query()->create([
        'user_id' => $admin->id,
        'name' => 'Clam shell',
        'is_default' => false,
        'is_active' => true,
    ]);
    $id = EncryptedId::encode((int) $exercise->id);

    $this->actingAs($admin)
        ->getJson('/api/admin/exercises/'.rawurlencode($id))
        ->assertOk()
        ->assertJsonPath('data.name', 'Clam shell')
        ->assertJsonPath('data.edit.name', 'Clam shell')
        ->assertJsonPath('data.edit.creater_type', 'me')
        ->assertJsonMissingPath('data.user_id')
        ->assertJsonStructure([
            'data' => [
                'id', 'name', 'is_active', 'is_default', 'can_delete', 'documents_count', 'desc', 'instructions', 'instruction_steps',
                'video_url', 'created_at', 'updated_at', 'owner_label', 'documents',
                'edit' => ['name', 'desc', 'instructions', 'video_url', 'target_munscle', 'body_area', 'difficulety_klevel', 'equipment_needed', 'creater_type', 'creater_therapist_id', 'creater_other_label', 'is_active', 'is_default'],
                'options' => ['therapists', 'body_areas', 'difficulties', 'target_muscles', 'not_specified'],
            ],
        ]);
});

it('rejects an exercise create with no name', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/exercises', ['creater_type' => 'me', 'is_active' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

it('rejects an import range that runs backwards', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/exercise-library-import', [
            'from_source_id' => 8,
            'to_source_id' => 2,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to_source_id']);
});

it('counts exercises that a wipe can delete', function (): void {
    $admin = User::factory()->admin()->create();
    Exercise::query()->create([
        'user_id' => $admin->id,
        'name' => 'Wipable',
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/exercise-library-import/wipe-preview?wipe_all=1')
        ->assertOk()
        ->assertJsonPath('data.count', 1);
});

it('redirects the exercise pages to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();
    $exercise = Exercise::query()->create([
        'user_id' => $admin->id,
        'name' => 'Redirected',
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->get('/admin-dashboard/exercises')
        ->assertOk()
        ->assertSee('id="root"', false);

    $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-library-import')
        ->assertOk()
        ->assertSee('id="root"', false);

    $details = $this->actingAs($admin)
        ->get('/admin-dashboard/exercise-details?exercise_id='.$exercise->id);

    $details->assertRedirect();
    $target = (string) $details->headers->get('Location');
    expect(parse_url($target, PHP_URL_PATH))->toBe('/admin-dashboard/exercise-details');
    parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
    expect(EncryptedId::decode((string) $query['exercise']))->toBe((int) $exercise->id);
});

it('keeps the filtered therapist token in the usage filter options so the select still matches', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $patient = User::factory()->patient()->create();
    $exercise = Exercise::query()->create(['user_id' => $admin->id, 'name' => 'Stable', 'is_default' => true, 'is_active' => true]);
    $injury = Injury::query()->create(['user_id' => $patient->id, 'therapist_id' => $therapist->id, 'title' => 'Case']);
    $session = WorkoutSession::query()->create(['injury_id' => $injury->id, 'therapist_id' => $therapist->id, 'session_date' => '2026-05-01']);
    SessionExercise::query()->create(['session_id' => $session->id, 'exercise_id' => $exercise->id, 'sets' => 3, 'reps' => 10]);
    $url = '/api/admin/exercises/'.rawurlencode(EncryptedId::encode((int) $exercise->id)).'/usage';

    $first = $this->actingAs($admin)->getJson($url)->assertOk();
    $token = (string) $first->json('data.therapist_filter_options.0.id');
    expect($token)->not->toBe('');

    $this->getJson($url.'?'.http_build_query(['therapist_id' => $token]))
        ->assertOk()
        ->assertJsonPath('data.therapist_filter_options.0.id', $token);
});
