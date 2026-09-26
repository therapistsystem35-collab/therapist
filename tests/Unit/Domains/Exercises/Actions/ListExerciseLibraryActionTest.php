<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\ListExerciseLibraryAction;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\ListExerciseLibraryData;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Users\Models\User;

it('lists admin exercise library rows with stats and filter options', function (): void {
    $admin = User::factory()->admin()->create();

    Exercise::query()->create([
        'name' => 'Admin Library Row',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
        'user_id' => $admin->getKey(),
    ]);

    $payload = app(ListExerciseLibraryAction::class)->execute(new ListExerciseLibraryData(
        panel: ExerciseApiPanel::Admin,
        query: new ExerciseLibraryQueryData(page: 1, perPage: 36, bodyArea: 'knee'),
    ));

    expect($payload['meta']['total'])->toBeGreaterThanOrEqual(1)
        ->and($payload)->toHaveKeys(['data', 'meta', 'stats', 'filterOptions'])
        ->and(collect($payload['data'])->pluck('name')->all())->toContain('Admin Library Row');
});

it('omits admin stats when includeStats is false', function (): void {
    $payload = app(ListExerciseLibraryAction::class)->execute(new ListExerciseLibraryData(
        panel: ExerciseApiPanel::Admin,
        query: new ExerciseLibraryQueryData(page: 1, perPage: 36, bodyArea: 'knee'),
        includeStats: false,
    ));

    expect($payload)->toHaveKeys(['data', 'meta', 'filterOptions'])
        ->and($payload)->not->toHaveKey('stats');
});

it('lists physio exercise library rows scoped to therapist and requires therapist id', function (): void {
    $therapist = User::factory()->therapist()->create();

    Exercise::query()->create([
        'name' => 'Physio Own Row',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
        'user_id' => $therapist->getKey(),
    ]);

    $payload = app(ListExerciseLibraryAction::class)->execute(new ListExerciseLibraryData(
        panel: ExerciseApiPanel::Physio,
        query: new ExerciseLibraryQueryData(page: 1, perPage: 36, librarySource: 'mine'),
        therapistUserId: (int) $therapist->getKey(),
        includeStats: true,
    ));

    expect($payload)->toHaveKeys(['data', 'meta', 'stats', 'filterOptions'])
        ->and($payload['filterOptions'])->toHaveKey('target_muscles_by_body_area')
        ->and(collect($payload['data'])->pluck('name')->all())->toContain('Physio Own Row');

    foreach ($payload['data'] as $row) {
        expect($row)->not->toHaveKey('creater_owner_label')
            ->and($row)->not->toHaveKey('email');
    }

    expect(fn () => app(ListExerciseLibraryAction::class)->execute(new ListExerciseLibraryData(
        panel: ExerciseApiPanel::Physio,
        query: new ExerciseLibraryQueryData,
        therapistUserId: null,
    )))->toThrow(\InvalidArgumentException::class);
});
