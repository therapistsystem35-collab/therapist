<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Empty State Component Architecture Guard (Phase 5)
|--------------------------------------------------------------------------
|
| Ensures the shared React <EmptyState> remains the canonical empty UI and
| that the deleted Filament empty-state CSS does not come back (the Blade views
| it scanned are gone: the frontend is React-only).
|
| Source: docs/[01] Checkpoints/empty-states/
|
*/

$projectRoot = dirname(__DIR__, 3);

it('keeps the React empty-state component as the only one', function () use ($projectRoot): void {
    $blade = $projectRoot.'/resources/views/components/ui/empty-state.blade.php';
    $react = $projectRoot.'/resources/js/spa/components/common/EmptyState.tsx';

    expect(is_file($blade))->toBeFalse();
    expect(is_file($react))->toBeTrue();
    expect(filesize($react))->toBeGreaterThan(0);
});

it('does not register deleted Filament empty-state CSS on SPA panels', function () use ($projectRoot): void {
    expect(is_file($projectRoot.'/public/css/filament/shared/empty-state.css'))->toBeFalse();

    foreach (['admin', 'physio', 'patient'] as $panel) {
        $styles = $projectRoot."/resources/js/spa/styles/{$panel}.css";
        expect(is_file($styles))->toBeTrue();
        $contents = (string) file_get_contents($styles);
        expect($contents)->not->toContain('empty-state.css');
        expect($contents)->not->toContain('public/css/filament');
    }
});
