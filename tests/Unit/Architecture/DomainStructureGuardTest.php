<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Domain structure architecture guards (Phase 7)
|--------------------------------------------------------------------------
|
| Source: docs/[01] Checkpoints/domain-structure/[01] phased-domain-structure-plan.md
|
| - No DTOs/ folders (canonical is DTO/)
| - No *Request.php rule bags under Domains Requests/Validation
| - Domains with Models/ must have Policies/ (except Phase 6 non-model allowlist —
|   those domains have no Models/ at all)
|
*/

test('no Domains DTOs folders remain', function (): void {
    $domainsRoot = dirname(__DIR__, 3).'/app/Domains';
    $found = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($domainsRoot, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isDir()) {
            continue;
        }

        if ($fileInfo->getFilename() === 'DTOs') {
            $found[] = str_replace($domainsRoot.'/', '', $fileInfo->getPathname());
        }
    }

    expect($found)->toBeEmpty(
        "Found DTOs/ folders (canonical is DTO/):\n".implode("\n", $found),
    );
});

test('no Domain Request-named rule bag classes remain', function (): void {
    $domainsRoot = dirname(__DIR__, 3).'/app/Domains';
    $found = [];

    foreach (['Requests', 'Validation'] as $folder) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($domainsRoot, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
                continue;
            }

            $path = $fileInfo->getPathname();

            if (! str_contains($path, DIRECTORY_SEPARATOR.$folder.DIRECTORY_SEPARATOR)) {
                continue;
            }

            if (str_ends_with($fileInfo->getFilename(), 'Request.php')) {
                $found[] = str_replace($domainsRoot.'/', '', $path);
            }
        }
    }

    expect($found)->toBeEmpty(
        "Found *Request.php under Domains Requests/Validation (use *Rules):\n".implode("\n", $found),
    );
});

test('domains with Models have Policies folders', function (): void {
    $domainsRoot = dirname(__DIR__, 3).'/app/Domains';
    $missing = [];

    foreach (scandir($domainsRoot) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $domainPath = $domainsRoot.DIRECTORY_SEPARATOR.$entry;

        if (! is_dir($domainPath)) {
            continue;
        }

        $hasModels = is_dir($domainPath.DIRECTORY_SEPARATOR.'Models');
        $hasPolicies = is_dir($domainPath.DIRECTORY_SEPARATOR.'Policies');

        if ($hasModels && ! $hasPolicies) {
            $missing[] = $entry;
        }
    }

    expect($missing)->toBeEmpty(
        "Domains with Models/ but no Policies/:\n".implode("\n", $missing)."\n".
        'Phase 6 allowlist is only for domains with no Models/ '.
        '(Automation, Backups, Analytics, AdminAnalytics).',
    );
});
