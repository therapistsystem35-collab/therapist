<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;

it('lists default active exercises and therapist-owned exercises for a physio', function () {
    $therapist = makeTherapistProfile();
    $other = makeTherapistProfile();

    Exercise::query()->create([
        'name' => 'Default active',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    Exercise::query()->create([
        'name' => 'Therapist custom',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $therapist->user_id,
        'is_active' => true,
        'is_default' => false,
    ]);

    Exercise::query()->create([
        'name' => 'Other therapist custom',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $other->user_id,
        'is_active' => true,
        'is_default' => false,
    ]);

    $results = app(ExerciseRepository::class)
        ->listForPhysioTherapistOrderedByName((int) $therapist->user_id);

    expect($results->pluck('name'))->toContain('Default active', 'Therapist custom')
        ->and($results->pluck('name'))->not->toContain('Other therapist custom');
});

it('aggregates physio library stats in a single query', function () {
    $therapist = makeTherapistProfile();
    $other = makeTherapistProfile();

    Exercise::query()->create([
        'name' => 'Default Active Stock',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    Exercise::query()->create([
        'name' => 'Default Inactive Hidden',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => false,
    ]);

    Exercise::query()->create([
        'name' => 'My Active Custom',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $therapist->user_id,
        'is_default' => false,
        'is_active' => true,
    ]);

    Exercise::query()->create([
        'name' => 'My Inactive Custom',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $therapist->user_id,
        'is_default' => false,
        'is_active' => false,
    ]);

    Exercise::query()->create([
        'name' => 'Other Therapist Custom',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $other->user_id,
        'is_default' => false,
        'is_active' => true,
    ]);

    $stats = app(ExerciseRepository::class)->physioLibraryStats((int) $therapist->user_id);

    expect($stats)->toBe([
        'total' => 3,
        'defaultLibrary' => 1,
        'myCustom' => 2,
        'myActive' => 1,
        'myInactive' => 1,
        'pinnedCount' => 0,
    ]);
});

it('orders physio library with therapist pins first then name', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;

    Exercise::query()->create([
        'name' => 'Alpha Default',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $pinned = Exercise::query()->create([
        'name' => 'Zebra Pinned',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $therapistUserId,
        'is_active' => true,
        'is_default' => false,
    ]);

    Exercise::query()->create([
        'name' => 'Beta Own',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $therapistUserId,
        'is_active' => true,
        'is_default' => false,
    ]);

    app(\App\Domains\Exercises\Actions\PinExerciseAction::class)->execute(
        new \App\Domains\Exercises\DTO\PinExerciseData(
            exerciseId: (int) $pinned->getKey(),
            therapistUserId: $therapistUserId,
        ),
    );

    $results = app(ExerciseRepository::class)->listForPhysioTherapistPinAware($therapistUserId);

    expect($results->pluck('name')->all())->toBe([
        'Zebra Pinned',
        'Alpha Default',
        'Beta Own',
    ])
        ->and((bool) $results->first()->is_pinned)->toBeTrue();

    $stats = app(ExerciseRepository::class)->physioLibraryStats($therapistUserId);
    expect($stats['pinnedCount'])->toBe(1);
});

it('reports when an exercise is referenced by session_exercise', function () {
    $exercise = Exercise::query()->create([
        'name' => 'Referenced',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);
    $session = WorkoutSession::factory()->create();

    SessionExercise::query()->create([
        'session_id' => $session->id,
        'exercise_id' => $exercise->id,
        'sets' => null,
        'reps' => null,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => null,
        'notes' => null,
    ]);

    expect(app(ExerciseRepository::class)->isReferencedBySessionExercise((int) $exercise->id))->toBeTrue();
});

it('returns false when exercise is not referenced by session_exercise', function () {
    $exercise = Exercise::query()->create([
        'name' => 'Unreferenced',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    expect(app(ExerciseRepository::class)->isReferencedBySessionExercise((int) $exercise->id))->toBeFalse();
});

it('finds an exercise by id', function () {
    $exercise = Exercise::query()->create([
        'name' => 'Find me',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $found = app(ExerciseRepository::class)->findById((int) $exercise->id);

    expect($found)->not->toBeNull()
        ->and($found->name)->toBe('Find me');
});

it('paginates the physio exercise library and filters by body area', function () {
    $therapist = makeTherapistProfile();

    foreach (range(1, 5) as $i) {
        Exercise::query()->create([
            'name' => sprintf('Knee drill %02d', $i),
            'desc' => null,
            'instructions' => null,
            'target_munscle' => null,
            'body_area' => 'knee',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    Exercise::query()->create([
        'name' => 'Shoulder drill',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $page = app(ExerciseRepository::class)->paginateForPhysioTherapist(
        (int) $therapist->user_id,
        new \App\Domains\Exercises\DTO\ExerciseLibraryQueryData(
            page: 1,
            perPage: 2,
            bodyArea: 'knee',
        ),
    );

    expect($page->total())->toBe(5)
        ->and($page->count())->toBe(2)
        ->and($page->hasMorePages())->toBeTrue()
        ->and($page->pluck('body_area')->unique()->all())->toBe(['knee']);
});

it('paginates the admin exercise card list and filters by active status', function () {
    Exercise::query()->create([
        'name' => 'Active A',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);
    Exercise::query()->create([
        'name' => 'Inactive B',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => false,
        'is_default' => true,
    ]);

    $page = app(ExerciseRepository::class)->paginateForAdminCardList(
        new \App\Domains\Exercises\DTO\ExerciseLibraryQueryData(
            page: 1,
            perPage: 10,
            activeStatus: 'active',
        ),
    );

    expect($page->total())->toBe(1)
        ->and($page->first()?->name)->toBe('Active A');
});
