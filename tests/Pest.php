<?php

/*
|--------------------------------------------------------------------------
| Test environment (must run before Laravel boots)
|--------------------------------------------------------------------------
|
| Docker Compose injects DB_DATABASE=therapist into the app container.
| PHPUnit does not override existing environment variables, so we force the
| testing database here before any test (or Pest.php) loads the application.
|
*/

$testEnv = [
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'pgsql',
    'DB_PORT' => '5432',
    'QUEUE_CONNECTION' => 'sync',
    'EXPORTS_QUEUE_DRIVER' => 'sync',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'MAIL_MAILER' => 'array',
    'BROADCAST_CONNECTION' => 'null',
    'LOG_CHANNEL' => 'single',
    'LOG_LEVEL' => 'debug',
    'OPENAI_LOG_ENABLED' => 'false',
    'CONTACT_TO_EMAIL' => 'info@theralink.cloud',
    'WHISH_ENABLED' => 'false',
    'BOOKING_MANAGE_TOKEN_KEY' => 'test-booking-manage-token-key-do-not-use',
    'BOOKING_IP_HASH_KEY' => 'test-booking-ip-hash-key-do-not-use',
    // Booking tests switch the feature and the phone codes on themselves; a developer .env must not.
    'BOOKING_ENABLED' => 'false',
    'BOOKING_OTP_ENABLED' => 'false',
    // WhatsApp: never a real Meta token or app secret from a developer .env (a Meta test without
    // Http::fake must not reach Graph).
    'META_WA_ACCESS_TOKEN' => '',
    'META_WA_VERIFY_TOKEN' => '',
    'META_APP_SECRET' => '',
    'TURNSTILE_SITE_KEY' => '1x00000000000000000000AA',
    'TURNSTILE_SECRET_KEY' => '1x0000000000000000000000000000000AA',
    // Keep rate-limit Feature tests cheap; production defaults live in config/theralink.php.
    // 10 is low enough to cut fill loops vs prod 60, high enough for multi-search Feature cases.
    'THERALINK_ADMIN_PATIENT_SEARCH_RATE_LIMIT' => '10',
    'THERALINK_EXERCISE_API_RATE_LIMIT' => '10',
    'THERALINK_LIVEWIRE_RATE_LIMIT_CAP' => '10',
];

// Local Docker Compose: force host, database, and credentials that match the
// compose network. On CI (GITHUB_ACTIONS), skip these so phpunit.xml and the
// workflow env block supply theralink_test / theralink.
// Browser runs use therapist_testing_iso so a Feature migrate:fresh cannot
// drop tables under an in-flight Playwright request. PEST_DB_DATABASE overrides.
if (! getenv('GITHUB_ACTIONS')) {
    $argv = implode(' ', array_map('strval', $_SERVER['argv'] ?? []));
    $browserSuite = str_contains($argv, '--testsuite=Browser')
        || str_contains($argv, '--testsuite Browser')
        || str_contains($argv, 'tests/Browser')
        || str_contains($argv, 'tests\\Browser');

    $testEnv['DB_HOST'] = getenv('PEST_DB_HOST') ?: 'postgres';
    $testEnv['DB_DATABASE'] = getenv('PEST_DB_DATABASE') ?: ($browserSuite ? 'therapist_testing_iso' : 'therapist_testing');
    $testEnv['DB_USERNAME'] = getenv('PEST_DB_USERNAME') ?: 'therapist';
    $testEnv['DB_PASSWORD'] = getenv('PEST_DB_PASSWORD') ?: 'secret';
}

require_once __DIR__.'/Support/assert-test-database.php';

// Applies to local Docker and CI alike: the effective database must be a test database.
assertSafeTestDatabase((string) ($testEnv['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: ''));

if (($testEnv['DB_DATABASE'] ?? '') === 'therapist_testing_iso') {
    ensureTestingDatabaseExists(
        (string) $testEnv['DB_HOST'],
        (string) $testEnv['DB_PORT'],
        (string) $testEnv['DB_USERNAME'],
        (string) $testEnv['DB_PASSWORD'],
        'therapist_testing_iso',
    );
}

foreach ($testEnv as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Unit/Domains');

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Unit/Core');

// Online booking: no booking WhatsApp template SID is configured in tests, so the log channel mode keeps
// any message (the optional OTP, reminders) in the log instead of failing. Tests of the real send path set
// the channel and the SIDs themselves. The public booking pages load their Tailwind entry through @vite,
// and tests have no build output, so Vite is faked here.
pest()->beforeEach(function (): void {
    config(['services.message_channel' => 'log']);
    $this->withoutVite();
})->in('Feature/Domains/Booking');

// Real commits across several database sessions (online booking concurrency, spec 22.3).
pest()->extend(Tests\Concurrency\ConcurrencyTestCase::class)
    ->in('Concurrency');

// RefreshDatabase is used on PestBrowserTestCase itself (committed migrate:fresh).
// Do not ->use(RefreshDatabase) here — a child trait would override and wrap tests
// in beginDatabaseTransaction(), which Playwright HTTP cannot see.
pest()->extend(Tests\Browser\PestBrowserTestCase::class)
    ->beforeEach(function (): void {
        // Feature/Unit keep SESSION_DRIVER=array from $testEnv above.
        // Real browsers need a cookie-capable driver for session continuity.
        config(['session.driver' => 'file']);
    })
    ->in('Browser');

require_once __DIR__.'/Unit/Domains/Support/helpers.php';
require_once __DIR__.'/Feature/Domains/Appointments/Support/AppointmentReminderTestHelpers.php';
require_once __DIR__.'/Unit/Core/AgenticAi/Support/case-agent-brief-http.php';

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function adminExerciseFormPayload(array $overrides = []): array
{
    $base = [
        'name' => '',
        'desc' => '',
        'instructions' => '',
        'target_munscle' => 'Not specified',
        'body_area' => 'Not specified',
        'difficulety_klevel' => 'Not specified',
        'equipment_needed' => '',
        'creater_type' => 'me',
        'creater_therapist_user_id' => '',
        'creater_other_label' => '',
        'is_active' => true,
        'is_default' => true,
    ];

    $merged = array_merge($base, $overrides);

    foreach (['target_munscle', 'body_area', 'difficulety_klevel'] as $key) {
        if (($merged[$key] ?? null) === null) {
            $merged[$key] = 'Not specified';
        }
    }

    foreach (['desc', 'instructions', 'equipment_needed'] as $key) {
        if (($merged[$key] ?? null) === null) {
            $merged[$key] = '';
        }
    }

    if (($merged['creater_therapist_user_id'] ?? null) === null) {
        $merged['creater_therapist_user_id'] = '';
    }

    return $merged;
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>
 */
function withTurnstile(array $payload = []): array
{
    return array_merge($payload, [
        'cf-turnstile-response' => 'test-turnstile-token',
    ]);
}

/**
 * Seed the configured session handler so a fingerprint.session_id is treated
 * as still alive by ClearStaleDeviceFingerprintSessionsAction.
 */
function seedLiveSessionStore(string $sessionId): void
{
    app('session')->getHandler()->write($sessionId, 'test-live-session');
}

use App\Core\Audit\Models\SystemError;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;

/**
 * @return object{entries: list<MessageLogged>}
 */
function listenForLogEntries(): object
{
    $bag = (object) ['entries' => []];

    Event::listen(MessageLogged::class, function (MessageLogged $event) use ($bag): void {
        $bag->entries[] = $event;
    });

    return $bag;
}

/**
 * @param  object{entries: list<MessageLogged>}  $bag
 * @param  callable(array<string, mixed>): bool|null  $contextMatcher
 */
function assertLogged(object $bag, string $message, string $level = 'error', ?callable $contextMatcher = null): void
{
    $matching = array_values(array_filter(
        $bag->entries,
        static fn (MessageLogged $event): bool => $event->message === $message && $event->level === $level,
    ));

    expect($matching)->not->toBeEmpty();

    if ($contextMatcher === null) {
        return;
    }

    expect($contextMatcher($matching[0]->context))->toBeTrue();
}

/**
 * @param  object{entries: list<MessageLogged>}  $bag
 * @return list<array<string, mixed>>
 */
function logContexts(object $bag): array
{
    return array_map(
        static fn (MessageLogged $event): array => $event->context,
        $bag->entries,
    );
}

function assertSystemErrorRecorded(string $eventSubstring, ?callable $traceMatcher = null): SystemError
{
    $error = SystemError::query()
        ->where(function ($query) use ($eventSubstring): void {
            $query->where('message_stack_trace', 'like', '%['.$eventSubstring.']%')
                ->orWhere('message_stack_trace', 'like', '%'.$eventSubstring.'%');
        })
        ->orderByDesc('id')
        ->first();

    expect($error)->not->toBeNull();

    if ($traceMatcher !== null) {
        expect($traceMatcher((string) $error->message_stack_trace))->toBeTrue();
    }

    return $error;
}
