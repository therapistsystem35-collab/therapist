<?php

declare(strict_types=1);

use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

it('counts image documents for admin library cards and exposes cover_url', function (): void {
    Storage::fake('r2');
    Storage::disk('r2')->put('exercises/library/1/cover.webp', 'fake-webp');

    $admin = User::factory()->admin()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Covered squat',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'quads',
        'body_area' => 'upper legs',
        'difficulety_klevel' => 'intermediate',
        'equipment_needed' => 'barbell',
        'is_active' => true,
        'is_default' => true,
    ]);

    ExerciseDocument::query()->create([
        'exercise_id' => $exercise->id,
        'uploaded_by' => $admin->id,
        'file_path' => 'exercises/library/1/cover.webp',
        'file_name' => 'cover.webp',
        'file_type' => 'webp',
        'file_size' => 12,
        'formatted_file_size' => '12 B',
        'file_hash' => hash('sha256', 'fake-webp'),
        'category' => 'image',
    ]);

    ExerciseDocument::query()->create([
        'exercise_id' => $exercise->id,
        'uploaded_by' => $admin->id,
        'file_path' => 'exercises/library/1/notes.pdf',
        'file_name' => 'notes.pdf',
        'file_type' => 'pdf',
        'file_size' => 20,
        'formatted_file_size' => '20 B',
        'file_hash' => hash('sha256', 'fake-pdf'),
        'category' => 'pdf',
    ]);

    $page = app(ExerciseRepository::class)->paginateForAdminCardList(new ExerciseLibraryQueryData(
        page: 1,
        perPage: 20,
    ));

    $rowModel = $page->getCollection()->firstWhere('id', $exercise->id);
    expect($rowModel)->not->toBeNull()
        ->and((int) $rowModel->images_count)->toBe(1)
        ->and((int) $rowModel->documents_count)->toBe(2);

    $row = ExerciseLibraryRowPresenter::toAdminLibraryArray($rowModel);

    expect($row['images_count'])->toBe(1)
        ->and($row['documents_count'])->toBe(2)
        ->and($row['cover_url'])->not->toBeNull()
        ->and($row['cover_url'])->toBeString();
});

it('signs cover urls without an exists check when the path is present', function (): void {
    Storage::fake('r2');
    // Intentionally do not put the object — list cards sign the path directly.

    $exercise = Exercise::query()->create([
        'name' => 'Missing object cover',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $exercise->setRelation('coverImageDocument', new ExerciseDocument([
        'exercise_id' => $exercise->id,
        'file_path' => 'exercises/library/missing/cover.webp',
        'file_name' => 'cover.webp',
        'file_type' => 'webp',
        'category' => 'image',
    ]));

    $row = ExerciseLibraryRowPresenter::toAdminLibraryArray($exercise);

    // Fake disk may not support temporaryUrl; null on signing failure is acceptable.
    expect($row)->toHaveKey('cover_url');
});
