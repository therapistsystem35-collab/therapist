<?php

declare(strict_types=1);

it('keeps exercises library URL state chips and infinite loading wired', function (): void {
    $source = file_get_contents(public_path('js/filament/filament/exercises.js'));
    $sharedSource = file_get_contents(public_path('js/filament/shared/exercise-library-list.js'));

    expect($source)->toContain(
        'applyUrlState()',
        "'target_muscle'",
        'syncUrlState()',
        'removeFilterChip(key)',
        'activeFilterChips',
        'initLoadMoreObserver()',
        'IntersectionObserver',
        'self.refetchLibrary(false, { withStats: true })',
    )
        ->and($sharedSource)->toContain('loadingMore');
});
