<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SPA API authorize presence guard (Phase 4)
|--------------------------------------------------------------------------
|
| Every JSON controller under app/Http/Controllers/Api/{Admin,Physio,Patient}
| must call Gate::authorize / $this->authorize, or use a shared portal/case
| resolve concern (which authorizes ownership). Auth probes and notification
| inbox helpers are allowlisted (service-scoped / auth-only).
|
*/

test('spa panel API controllers authorize via Gate or shared resolve concerns', function (): void {
    $root = dirname(__DIR__, 3).'/app/Http/Controllers/Api';
    $scopes = ['Admin', 'Physio', 'Patient'];

    /** @var list<string> $allowlistRelative */
    $allowlistRelative = [
        // Role middleware + PatientPortalService viewer scoping (Batch I home).
        'Patient/PatientHomeController.php',
    ];

    $violations = [];

    foreach ($scopes as $scope) {
        $dir = $root.'/'.$scope;
        if (! is_dir($dir)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
                continue;
            }

            $path = $fileInfo->getPathname();
            if (str_contains($path, DIRECTORY_SEPARATOR.'Concerns'.DIRECTORY_SEPARATOR)) {
                continue;
            }

            $relative = str_replace($root.'/', '', $path);
            if (in_array($relative, $allowlistRelative, true)) {
                continue;
            }

            $content = (string) file_get_contents($path);
            $hasGate = str_contains($content, 'Gate::authorize')
                || preg_match('/\$this->authorize\s*\(/', $content) === 1;
            $hasSharedResolve = str_contains($content, 'ResolvesPhysioCaseContext')
                || str_contains($content, 'ResolvesPatientPortalContext');

            if ($hasGate || $hasSharedResolve) {
                continue;
            }

            $violations[] = $relative;
        }
    }

    expect($violations)->toBeEmpty(
        "SPA API controllers missing Gate::authorize / shared resolve concern:\n- ".implode("\n- ", $violations),
    );
});
