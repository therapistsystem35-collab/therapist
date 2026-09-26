<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Empty State Component Architecture Guard (Phase 5)
|--------------------------------------------------------------------------
|
| Ensures the shared <x-ui.empty-state> remains the canonical empty UI and
| that migrated weak/legacy BEM empty classes do not return in Blade views.
|
| Source: docs/[01] Checkpoints/empty-states/
|
*/

$projectRoot = dirname(__DIR__, 3);

it('keeps the shared empty-state component non-empty', function () use ($projectRoot): void {
    $path = $projectRoot.'/resources/views/components/ui/empty-state.blade.php';

    expect(is_file($path))->toBeTrue();
    expect(filesize($path))->toBeGreaterThan(0);
});

it('keeps shared empty-state CSS registered for panels', function () use ($projectRoot): void {
    $cssPath = $projectRoot.'/public/css/filament/shared/empty-state.css';
    expect(is_file($cssPath))->toBeTrue();
    expect(filesize($cssPath))->toBeGreaterThan(0);

    foreach (['admin', 'physio', 'patient'] as $panel) {
        $styles = $projectRoot."/resources/views/filament/{$panel}/styles.blade.php";
        expect(is_file($styles))->toBeTrue();
        $contents = (string) file_get_contents($styles);
        expect($contents)->toContain('css/filament/shared/empty-state.css');
    }
});

it('denies migrated legacy empty-state BEM classes in Blade views', function () use ($projectRoot): void {
    $denylist = [
        'billing-page__empty',
        'admins-page__empty',
        'therapists-page__empty',
        'whish-pay-page__empty',
        'plan-details-page__empty',
        'system-errors-page__empty',
        'contact-submissions-page__empty',
        'exercises-page__empty',
        'templates-page__empty',
        'admin-dashboard__stat-empty',
        'admin-dashboard__online-sheet-empty',
        'admin-dashboard__activity-empty',
        'admin-analytics__empty',
        'table-empty-state',
        'physio-subscription-history__empty',
        'at-empty',
        'pcd-docs-empty',
        'mh-empty-inline',
        'cd-sessions-empty',
        'cd-session-exercises-empty',
        'td-cases-empty',
        'physio-daily-briefing__empty',
        'panel-page-search__empty',
        'leads-page__empty',
        'notif-empty',
        'plans-view-mode__empty',
        'is-empty-state',
        'analytics-chart-empty__',
        'admin-exercise-details__sessions-empty',
        'pcd-empty-title',
        'pcd-empty-sub',
    ];

    $viewsPath = $projectRoot.'/resources/views';
    $realViewsPath = realpath($viewsPath);
    expect($realViewsPath)->not->toBeFalse();

    $violations = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($realViewsPath, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }

        $fullPath = $fileInfo->getPathname();
        $relativePath = str_replace('\\', '/', substr($fullPath, strlen($realViewsPath) + 1));

        if (str_starts_with($relativePath, 'exports/')) {
            continue;
        }

        $content = file_get_contents($fullPath);
        if ($content === false) {
            continue;
        }

        foreach ($denylist as $needle) {
            if (str_contains($content, $needle)) {
                $violations[] = "{$relativePath} contains forbidden empty-state class fragment: {$needle}";
            }
        }
    }

    expect($violations)->toBeEmpty(
        "Legacy empty-state classes found:\n".implode("\n", $violations),
    );
});
