<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Design system import guard (Phase 2)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (rules in 2.7, guards in Progress), deleted when done (git history).
| Originally 6-design-system-plan.md, retired in 56bc5111 (see git history).
|
| Pages and shells use components/common/Button. The laralcn button stays in
| the sidebar. BusyButton's spinner lives inside Button; nothing imports
| the old export.
|
*/

test('pages and shells do not import laralcn Button or BusyButton', function (): void {
    $root = dirname(__DIR__, 3);
    $violations = [];

    foreach (['resources/js/spa/pages', 'resources/js/spa/shells'] as $relative) {
        $directory = $root.'/'.$relative;
        if (! is_dir($directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.tsx')) {
                continue;
            }

            $path = $file->getPathname();
            if (str_contains($path, '/shells/') && str_contains($path, 'Sidebar')) {
                continue;
            }

            $contents = (string) file_get_contents($path);
            if (str_contains($contents, 'laralcn/Button') || str_contains($contents, 'loading/BusyButton')) {
                $violations[] = str_replace($root.'/', '', $path);
            }
        }
    }

    expect($violations)->toBe([]);
});
