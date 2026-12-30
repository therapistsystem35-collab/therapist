<?php

use App\Core\Audit\Models\SystemError;
use App\Domains\Booking\Services\BookingPlanEntitlement;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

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
    // Docker injects the production cost (12): about 250 ms per hash, paid by every login and password test.
    'BCRYPT_ROUNDS' => '4',
    'DB_CONNECTION' => 'pgsql',
    'DB_PORT' => '5432',
    'QUEUE_CONNECTION' => 'sync',
    'EXPORTS_QUEUE_DRIVER' => 'sync',
    'LONG_QUEUE_DRIVER' => 'sync',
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
    // WhatsApp: never a real Meta token or app secret from a developer .env (a Meta test without
    // Http::fake must not reach Graph).
    'META_WA_ACCESS_TOKEN' => '',
    'META_WA_VERIFY_TOKEN' => '',
    'META_APP_SECRET' => '',
    // A developer .env may point Graph at the local fake inbox; tests fake graph.facebook.com.
    'META_WA_BASE_URL' => 'https://graph.facebook.com',
    'BOOKING_IP_HASH_KEY' => 'test-booking-ip-hash-key-do-not-use',
    'BOOKING_CODE_HASH_KEY' => 'test-booking-code-hash-key-do-not-use',
    'BOOKING_STATS_SALT' => 'test-booking-stats-salt-do-not-use',
    // Booking tests switch the feature and the phone codes on themselves; a developer .env must not.
    'BOOKING_ENABLED' => 'false',
    'BOOKING_OTP_ENABLED' => 'false',
    // A developer .env may switch Turnstile off; enforcement and widget tests need it on.
    'TURNSTILE_ENABLED' => 'true',
    'TURNSTILE_SITE_KEY' => '1x00000000000000000000AA',
    'TURNSTILE_SECRET_KEY' => '1x0000000000000000000000000000000AA',
    // Keep rate-limit Feature tests cheap; production defaults live in config/theralink.php.
    // 10 is low enough to cut fill loops vs prod 60, high enough for multi-search Feature cases.
    'THERALINK_ADMIN_PATIENT_SEARCH_RATE_LIMIT' => '10',
    'THERALINK_API_RATE_LIMIT_CAP' => '10',
];

// Local Docker Compose: force host, database, and credentials that match the
// compose network. On CI (GITHUB_ACTIONS), skip these so phpunit.xml and the
// workflow env block supply theralink_test / theralink.
// Two runs must never share one database: a Feature migrate:fresh drops tables
// under the other run. Give each agent or job its own name with PEST_DB_DATABASE
// (therapist_testing_<name>); it is created on first use.
if (! getenv('GITHUB_ACTIONS')) {
    $testEnv['DB_HOST'] = getenv('PEST_DB_HOST') ?: 'postgres';
    $testEnv['DB_DATABASE'] = getenv('PEST_DB_DATABASE') ?: 'therapist_testing';
    $testEnv['DB_USERNAME'] = getenv('PEST_DB_USERNAME') ?: 'therapist';
    $testEnv['DB_PASSWORD'] = getenv('PEST_DB_PASSWORD') ?: 'secret';
}

require_once __DIR__.'/Support/assert-test-database.php';

// Applies to local Docker and CI alike: the effective database must be a test database.
assertSafeTestDatabase((string) ($testEnv['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: ''));

if (! getenv('GITHUB_ACTIONS')) {
    ensureTestingDatabaseExists(
        (string) $testEnv['DB_HOST'],
        (string) $testEnv['DB_PORT'],
        (string) $testEnv['DB_USERNAME'],
        (string) $testEnv['DB_PASSWORD'],
        (string) $testEnv['DB_DATABASE'],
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

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Unit/Domains');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Unit/Core');

// Online booking: the public booking pages load their entry through @vite, and tests have no build
// output, so Vite is faked here. WhatsApp sends go to the no-op channel bound in TestCase.
pest()->beforeEach(function (): void {
    $this->withoutVite();
    allowOnlineBookingOnEveryPlan();
})->in('Feature/Domains/Booking');

require_once __DIR__.'/Unit/Domains/Support/helpers.php';
require_once __DIR__.'/Feature/Domains/Appointments/Support/AppointmentReminderTestHelpers.php';
require_once __DIR__.'/Unit/Core/AgenticAi/Support/case-agent-brief-http.php';
require_once __DIR__.'/Support/SpaDocument.php';
require_once __DIR__.'/Feature/Domains/Booking/Support/BookingCodeTestHelpers.php';

/**
 * Online booking is a plan lever that is off by default. Booking tests are about the flows, not the
 * plan, so they treat every therapist's plan as including it; tests of the lever itself do not call this.
 */
function allowOnlineBookingOnEveryPlan(): void
{
    app()->instance(BookingPlanEntitlement::class, new class(app(FeatureAccessService::class)) extends BookingPlanEntitlement
    {
        public function allows(int $therapistId): bool
        {
            return true;
        }
    });
}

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
