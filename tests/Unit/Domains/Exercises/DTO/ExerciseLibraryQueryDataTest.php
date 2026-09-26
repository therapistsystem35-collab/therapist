<?php

declare(strict_types=1);

use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;

it('treats defaultFilter as a list filter', function (): void {
    expect((new ExerciseLibraryQueryData)->hasListFilters())->toBeFalse()
        ->and((new ExerciseLibraryQueryData(defaultFilter: 'default'))->hasListFilters())->toBeTrue()
        ->and((new ExerciseLibraryQueryData(defaultFilter: 'custom'))->hasListFilters())->toBeTrue()
        ->and((new ExerciseLibraryQueryData(activeStatus: 'active'))->hasListFilters())->toBeTrue()
        ->and((new ExerciseLibraryQueryData(search: 'ab'))->hasListFilters())->toBeTrue();
});

it('treats active as the physio baseline while admin keeps all', function (): void {
    $physioDefault = new ExerciseLibraryQueryData(activeStatus: ExerciseLibraryQueryData::PHYSIO_DEFAULT_ACTIVE_STATUS);

    expect(ExerciseLibraryQueryData::PHYSIO_DEFAULT_ACTIVE_STATUS)->toBe('active')
        ->and($physioDefault->hasListFilters('active'))->toBeFalse()
        ->and((new ExerciseLibraryQueryData(activeStatus: 'all'))->hasListFilters('active'))->toBeTrue()
        ->and((new ExerciseLibraryQueryData)->activeStatus)->toBe('all')
        ->and((new ExerciseLibraryQueryData)->hasListFilters())->toBeFalse();
});

it('parses physio input with active only as the default and fallback', function (): void {
    expect(ExerciseLibraryQueryData::fromPhysioInput([])->activeStatus)->toBe('active')
        ->and(ExerciseLibraryQueryData::fromPhysioInput(['active_status' => 'bogus'])->activeStatus)->toBe('active')
        ->and(ExerciseLibraryQueryData::fromPhysioInput(['active_status' => 'all'])->activeStatus)->toBe('all')
        ->and(ExerciseLibraryQueryData::fromPhysioInput(['active_status' => 'inactive', 'body_area' => ' knee '])->bodyArea)->toBe('knee');
});
