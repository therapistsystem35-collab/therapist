<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Exercises\Support\ExerciseImageStorage;
use App\Domains\Exercises\Support\ExerciseXlsxReader;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

it('reuses a cached list cover url without resigning', function (): void {
    $path = 'exercises/library/cover-cache.webp';
    $cacheKey = 'exercises.cover_tmpurl.'.hash('xxh128', $path);
    Cache::put($cacheKey, 'https://signed.example/cover-cache.webp', 720);

    expect(ExerciseImageStorage::cachedListCoverUrl($path))
        ->toBe('https://signed.example/cover-cache.webp');
});

it('returns null for an empty cover path', function (): void {
    expect(ExerciseImageStorage::cachedListCoverUrl(''))->toBeNull();
});

it('omits desc and instructions from admin and physio library card arrays', function (): void {
    $therapist = User::factory()->therapist()->create();

    $exercise = Exercise::query()->create([
        'name' => 'Slim Card',
        'desc' => 'Long description text',
        'instructions' => 'Do three sets',
        'video_url' => 'https://example.test/v',
        'target_munscle' => 'quads',
        'body_area' => 'upper legs',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
        'user_id' => $therapist->getKey(),
    ]);
    $exercise->images_count = 0;
    $exercise->documents_count = 0;

    $adminRow = ExerciseLibraryRowPresenter::toAdminLibraryArray($exercise);
    $physioRow = ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, (int) $therapist->getKey());

    expect($adminRow)->not->toHaveKey('desc')
        ->and($adminRow)->not->toHaveKey('instructions')
        ->and($adminRow['name'])->toBe('Slim Card')
        ->and($physioRow)->not->toHaveKey('desc')
        ->and($physioRow)->not->toHaveKey('instructions')
        ->and($physioRow['name'])->toBe('Slim Card');
});

it('memoizes parsed excel rows by path and mtime', function (): void {
    $path = sys_get_temp_dir().'/theralink-xlsx-cache-'.uniqid('', true).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['exerciseId', 'name', 'bodyPart', 'equipment', 'target', 'secondaryMuscles', 'instructions'],
        [1, 'Sit-up', 'waist', 'body weight', 'abs', null, 'Lie down.'],
        [2, 'Push-up', 'chest', 'body weight', 'pectorals', null, 'Lower.'],
    ]);
    (new Xlsx($spreadsheet))->save($path);

    try {
        $mtime = (string) filemtime($path);
        $cacheKey = 'exercises.xlsx.parsed.'.hash('xxh128', $path).'.'.$mtime;
        Cache::forget($cacheKey);

        $reader = new ExerciseXlsxReader($path);
        expect($reader->rows())->toHaveCount(2)
            ->and(Cache::has($cacheKey))->toBeTrue();

        expect($reader->rows(1, 1))->toHaveCount(1)
            ->and($reader->rows(1, 1)[0]->name)->toBe('Sit-up')
            ->and(Cache::has($cacheKey))->toBeTrue();
    } finally {
        @unlink($path);
    }
});

it('bounds session picker results and ignores one-character search', function (): void {
    $therapist = makeTherapistProfile();
    $therapistUserId = (int) $therapist->user_id;

    for ($i = 1; $i <= 45; $i++) {
        Exercise::query()->create([
            'name' => sprintf('Picker Drill %02d', $i),
            'desc' => null,
            'instructions' => null,
            'target_munscle' => null,
            'body_area' => null,
            'difficulety_klevel' => null,
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    Exercise::query()->create([
        'name' => 'Zebra UniqueName',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $repo = app(ExerciseRepository::class);

    $empty = $repo->paginateOrSearchForPhysioSessionPicker($therapistUserId, '', 40);
    expect($empty)->toHaveCount(40);

    $oneChar = $repo->paginateOrSearchForPhysioSessionPicker($therapistUserId, 'Z', 40);
    expect($oneChar)->toHaveCount(40);

    $search = $repo->paginateOrSearchForPhysioSessionPicker($therapistUserId, 'Zebra', 40);
    expect($search)->toHaveCount(1)
        ->and($search->first()->name)->toBe('Zebra UniqueName');
});

it('skips admin stats forget while import is busy and clears once on end', function (): void {
    Cache::put(AdminExerciseLibraryStatsCache::KEY, [
        'total' => 9,
        'active' => 9,
        'inactive' => 0,
        'default_library' => 9,
        'with_images' => 0,
        'without_images' => 9,
    ], 60);

    AdminExerciseLibraryStatsCache::beginImportBusy();
    AdminExerciseLibraryStatsCache::forgetUnlessImportBusy();

    expect(Cache::has(AdminExerciseLibraryStatsCache::KEY))->toBeTrue()
        ->and(Cache::get(AdminExerciseLibraryStatsCache::IMPORT_BUSY_KEY))->toBeTrue();

    app(CreateExerciseAction::class)->execute(new CreateExerciseData(
        name: 'Import Busy Create',
        desc: null,
        instructions: null,
        targetMuscle: null,
        bodyArea: null,
        difficultyLevel: null,
        equipmentNeeded: null,
    ));

    expect(Cache::has(AdminExerciseLibraryStatsCache::KEY))->toBeTrue();

    AdminExerciseLibraryStatsCache::endImportBusy();

    expect(Cache::has(AdminExerciseLibraryStatsCache::IMPORT_BUSY_KEY))->toBeFalse()
        ->and(Cache::has(AdminExerciseLibraryStatsCache::KEY))->toBeFalse();
});
