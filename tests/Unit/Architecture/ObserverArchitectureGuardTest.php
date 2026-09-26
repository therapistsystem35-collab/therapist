<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Observer architecture guard
|--------------------------------------------------------------------------
|
| TheraLink DDD rule: "No business logic in Observers".
|
| Observers must only perform:
| 1. Pure technical derived search indexing (e.g., phone normalization, metaphone)
| 2. Infrastructure cache invalidation (e.g., bustAnalyticsCache)
|
| Observers MUST NOT:
| - Dispatch domain events (events belong at the end of Actions)
| - Execute domain business actions or services
| - Contain HTTP request handling
| - Perform arbitrary multi-table database mutations
|
*/

test('all observer classes are final and adhere to the no business logic rule', function (): void {
    $observersRoot = dirname(__DIR__, 3).'/app';
    $observerFiles = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($observersRoot, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }

        if (str_ends_with($fileInfo->getFilename(), 'Observer.php')) {
            $observerFiles[] = $fileInfo->getPathname();
        }
    }

    expect($observerFiles)->not->toBeEmpty();

    $forbiddenPatterns = [
        'Action' => '/use\s+App\\\Domains\\\[^;]+Action;/m',
        'Service' => '/use\s+App\\\Domains\\\[^;]+Service;/m',
        'event_dispatch' => '/\b(event\(|Event::dispatch\()/m',
        'http_request' => '/\b(request\(|Request::)/m',
    ];

    $violations = [];

    foreach ($observerFiles as $file) {
        $content = file_get_contents($file);
        $shortPath = str_replace(dirname(__DIR__, 3).'/', '', $file);

        // Verify class is declared final
        if (! preg_match('/^final\s+class\s+\w+Observer/m', $content)) {
            $violations[] = "{$shortPath}: must be declared final";
        }

        // Verify strict types
        if (! str_contains($content, 'declare(strict_types=1);')) {
            $violations[] = "{$shortPath}: missing declare(strict_types=1);";
        }

        // Verify no forbidden imports or calls
        foreach ($forbiddenPatterns as $rule => $pattern) {
            if (preg_match($pattern, $content)) {
                $violations[] = "{$shortPath}: violates '{$rule}' (Observers must not contain domain actions/services/events/requests)";
            }
        }
    }

    expect($violations)->toBeEmpty(
        "Observer architecture violations found:\n".implode("\n", $violations),
    );
});
