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
