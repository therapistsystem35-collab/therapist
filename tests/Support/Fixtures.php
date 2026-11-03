<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Recorded fixtures (S0.3 of 8-react-only-frontend-plan.md)
|--------------------------------------------------------------------------
|
| Each contract test has a recorder that writes what today's output does to a
| JSON file, and assertions that read it back. Recorders only run when
| RECORD_FIXTURES=1 is set:
|
|   docker compose -f docker-compose.yml -f docker-compose.local.yml exec \
|     -e RECORD_FIXTURES=1 -e PEST_DB_DATABASE=therapist_testing_<name> app \
|     php artisan test --compact --filter=records <test file>
|
| Re-record only when today's output is meant to change, and commit the diff.
|
*/

use Illuminate\Support\Facades\URL;

/**
 * Absolute URLs in the fixtures must not depend on a developer's APP_URL.
 */
function pinFixtureAppUrl(): void
{
    config(['app.url' => 'https://theralink.test']);
    URL::forceRootUrl('https://theralink.test');
    URL::forceScheme('https');
}

function recordingFixtures(): bool
{
    return getenv('RECORD_FIXTURES') === '1';
}

function fixturePath(string $relative): string
{
    return dirname(__DIR__, 2).'/'.ltrim($relative, '/');
}

/**
 * @param  array<mixed>  $data
 */
function writeJsonFixture(string $relative, array $data): void
{
    $path = fixturePath($relative);
    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0775, true);
    }

    file_put_contents(
        $path,
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n",
    );
}

/**
 * @return array<mixed>
 */
function readJsonFixture(string $relative): array
{
    $path = fixturePath($relative);
    if (! is_file($path)) {
        throw new RuntimeException("Missing fixture {$relative}. Record it with RECORD_FIXTURES=1 (tests/Support/Fixtures.php).");
    }

    return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
}

function collapseWhitespace(string $text): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $text));
}
