<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Exercise upload rate-limit bypass allowlist
|--------------------------------------------------------------------------
|
| `bypassRateLimit: true` must only be constructed inside the library-import
| upload path. Interactive Filament/Livewire uploads must never set it.
|
*/

$projectRoot = dirname(__DIR__, 3);
$appRoot = $projectRoot.'/app';

$allowedRelativePaths = [
    'Domains/Exercises/Actions/UploadExerciseDocumentFileAction.php',
];

it('allows bypassRateLimit true only in the library-import upload action', function () use ($appRoot, $allowedRelativePaths): void {
    $pattern = '/bypassRateLimit\s*:\s*true/';
    $violations = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($appRoot, FilesystemIterator::SKIP_DOTS),
    );

    /** @var SplFileInfo $file */
    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $absolute = $file->getPathname();
        $relative = ltrim(str_replace($appRoot, '', $absolute), DIRECTORY_SEPARATOR);
        $relative = str_replace('\\', '/', $relative);

        $contents = (string) file_get_contents($absolute);
        if (! preg_match($pattern, $contents)) {
            continue;
        }

        if (! in_array($relative, $allowedRelativePaths, true)) {
            $violations[] = $relative;
        }
    }

    expect($violations)->toBe(
        [],
        'bypassRateLimit: true found outside allowlist: '.implode(', ', $violations),
    );
});

it('keeps interactive UploadExerciseDocumentFileData free of bypassRateLimit', function () use ($projectRoot): void {
    $path = $projectRoot.'/app/Domains/Exercises/DTO/UploadExerciseDocumentFileData.php';
    $contents = (string) file_get_contents($path);

    expect($contents)->not->toContain('bypassRateLimit');
});
