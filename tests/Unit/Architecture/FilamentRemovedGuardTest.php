<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Filament / Livewire removed guard (Stage 10 / F6)
|--------------------------------------------------------------------------
|
| Filament panels and Livewire runtime are gone. This guard keeps them
| from returning in app code, configs, bootstrap, or Composer require.
|
| Optional soft check: vendor/filament and vendor/livewire must not exist
| after a clean install (CI must not cache stale vendor trees).
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (rules in 2.7, guards in Progress), deleted when done (git history).
| Originally 7-real-react-ui-plan.md Stage 10, retired in 56bc5111 (see git history).
|
*/

$projectRoot = dirname(__DIR__, 3);

it('does not keep Filament or Livewire application trees on disk', function () use ($projectRoot): void {
    $forbidden = [
        'app/Filament',
        'app/Livewire',
        'app/Providers/Filament',
        'app/Providers/FilamentLivewireServiceProvider.php',
        'app/Core/Filament',
        'config/filament.php',
        'config/livewire.php',
        'resources/views/filament',
        'resources/views/livewire',
        'resources/css/app.css',
        'resources/css/filament-panel.css',
        'public/css/filament',
    ];

    $present = [];

    foreach ($forbidden as $relative) {
        $path = $projectRoot.'/'.$relative;

        if (file_exists($path)) {
            $present[] = $relative;
        }
    }

    expect($present)->toBeEmpty(
        "Filament/Livewire paths must stay deleted:\n".implode("\n", $present),
    );
});

it('does not reference Filament or Livewire namespaces in app, routes, config, or bootstrap', function () use ($projectRoot): void {
    $roots = [
        $projectRoot.'/app',
        $projectRoot.'/routes',
        $projectRoot.'/config',
        $projectRoot.'/bootstrap',
    ];

    // Match literal PHP source: Filament\, Livewire\, App\Filament, App\Livewire
    $sourcePattern = '/(?<![\w\\\\])Filament\\\\|(?<![\w\\\\])Livewire\\\\|App\\\\Filament|App\\\\Livewire/';

    $violations = [];

    foreach ($roots as $root) {
        if (! is_dir($root)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
                continue;
            }

            $pathname = $fileInfo->getPathname();
            $contents = (string) file_get_contents($pathname);

            if (! preg_match($sourcePattern, $contents)) {
                continue;
            }

            $relative = str_replace($projectRoot.'/', '', $pathname);

            foreach (preg_split("/\r\n|\n|\r/", $contents) as $lineNumber => $line) {
                if (preg_match($sourcePattern, $line) === 1) {
                    $violations[] = $relative.':'.($lineNumber + 1).': '.trim($line);
                }
            }
        }
    }

    expect($violations)->toBeEmpty(
        "Filament/Livewire namespace leftovers:\n".implode("\n", $violations),
    );
});

it('does not require filament/filament or livewire/livewire in composer.json', function () use ($projectRoot): void {
    $composerPath = $projectRoot.'/composer.json';
    expect(is_file($composerPath))->toBeTrue();

    /** @var array{require?: array<string, string>, require-dev?: array<string, string>} $composer */
    $composer = json_decode((string) file_get_contents($composerPath), true, 512, JSON_THROW_ON_ERROR);

    $packages = array_merge(
        array_keys($composer['require'] ?? []),
        array_keys($composer['require-dev'] ?? []),
    );

    expect($packages)
        ->not->toContain('filament/filament')
        ->and($packages)->not->toContain('livewire/livewire');
});

it('does not leave stale vendor/filament or vendor/livewire directories', function () use ($projectRoot): void {
    $stale = [];

    foreach (['vendor/filament', 'vendor/livewire'] as $relative) {
        if (is_dir($projectRoot.'/'.$relative)) {
            $stale[] = $relative;
        }
    }

    expect($stale)->toBeEmpty(
        "Stale vendor trees present (reinstall without caching Filament/Livewire):\n".implode("\n", $stale),
    );
});
