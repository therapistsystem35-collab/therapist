<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Unbounded list / batch-only call-site guard (§11)
|--------------------------------------------------------------------------
|
| findAllPendingFollowUpsForTherapist is for the monthly neglected-cases
| mail job only. Filament / Livewire / HTTP must use the limited finder.
|
*/

test('findAllPendingFollowUpsForTherapist is not called from Filament, Livewire, or HTTP', function (): void {
    $roots = [
        dirname(__DIR__, 3).'/app/Filament',
        dirname(__DIR__, 3).'/app/Livewire',
        dirname(__DIR__, 3).'/app/Http',
    ];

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

            $content = (string) file_get_contents($fileInfo->getPathname());

            if (str_contains($content, 'findAllPendingFollowUpsForTherapist')) {
                $violations[] = str_replace(dirname(__DIR__, 3).'/', '', $fileInfo->getPathname());
            }
        }
    }

    expect($violations)->toBeEmpty(
        "Batch-only findAllPendingFollowUpsForTherapist used from UI layers:\n".implode("\n", $violations),
    );
});

test('admin payment listAll hydrate path is removed; UI must paginate', function (): void {
    $repo = (string) file_get_contents(dirname(__DIR__, 3).'/app/Domains/Subscriptions/Repositories/PaymentRepository.php');
    $service = (string) file_get_contents(dirname(__DIR__, 3).'/app/Domains/Subscriptions/Services/AdminBillingService.php');

    expect($repo)->not->toMatch('/function\s+listAll\s*\(/')
        ->and($service)->not->toMatch('/function\s+listAll\s*\(/')
        ->and($service)->toContain('function paginateAll');
});
