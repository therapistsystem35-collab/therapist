<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Users\Models\User;

it('keeps physio library rows free of admin creator PII fields', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'physio-owner@example.test',
        'first_name' => 'Pat',
        'last_name' => 'Owner',
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Physio Owned',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
        'user_id' => $therapist->getKey(),
    ]);
    $exercise->setRelation('createrUser', $therapist);

    $row = ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, (int) $therapist->getKey());

    expect($row)->not->toHaveKey('creater_owner_label')
        ->and($row)->not->toHaveKey('email')
        ->and(json_encode($row))->not->toContain('physio-owner@example.test');
});

it('allows admin library rows to include creater_owner_label with email', function (): void {
    $owner = User::factory()->therapist()->create([
        'email' => 'creator@example.test',
        'first_name' => 'Casey',
        'last_name' => 'Creator',
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Admin Owned',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
        'user_id' => $owner->getKey(),
    ]);
    $exercise->setRelation('createrUser', $owner);
    $exercise->images_count = 0;
    $exercise->documents_count = 0;

    $row = ExerciseLibraryRowPresenter::toAdminLibraryArray($exercise);

    expect($row)->toHaveKey('creater_owner_label')
        ->and($row['creater_owner_label'])->toContain('creator@example.test');
});
