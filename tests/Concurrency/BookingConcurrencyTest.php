<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

require_once dirname(__DIR__).'/Feature/Domains/Booking/Support/CreateRequestTestHelpers.php';

/*
|--------------------------------------------------------------------------
| Online booking concurrency (spec 22.3, T6 recon addendum section 7)
|--------------------------------------------------------------------------
|
| Real processes, real commits, one booking test database. Each worker widens
| the gap between "the slot is free" and "insert" with a short sleep, so
| without the therapist lock these tests over book. With it, the count is exact.
|
*/

const CONCURRENCY_SLEEP_MS = 250;

/**
 * Real clock: the workers cannot share travelTo. A slot three days out at 10:00,
 * on a 15 minute grid so both the 60 and the 45 minute session start there.
 *
 * @param  list<int>  $capacities
 * @return array{0: User, 1: list<TherapistLocation>, 2: string}
 */
function concurrencySetUp(array $capacities, array $settings = []): array
{
    config()->set('booking.enabled', true);
    config()->set('booking.phone_hash_key', 'test-booking-phone-hash-key');

    [$therapist, , $locations] = availabilityScenario(array_merge(['slot_step_min' => 15], $settings), $capacities);

    foreach ($locations as $location) {
        availabilityHours($therapist, $location, [0, 1, 2, 3, 4, 5, 6], '08:00', '20:00');
    }

    $date = now()->setTimezone('Asia/Beirut')->addDays(3)->toDateString();

    return [$therapist, $locations, $date];
}

/**
 * Starts one process per job, waits until all have booted, opens the gate, and
 * collects each process's result line.
 *
 * @param  list<array<string, mixed>>  $jobs
 * @return list<array<string, mixed>>
 */
function concurrencyRun(array $jobs, ?Closure $whileRunning = null): array
{
    $dir = sys_get_temp_dir().'/booking-conc-'.bin2hex(random_bytes(4));
    mkdir($dir);
    $gate = $dir.'/gate';

    $db = config('database.connections.pgsql');
    $env = array_merge(getenv(), [
        'APP_ENV' => 'testing',
        'APP_KEY' => (string) config('app.key'),
        'DB_CONNECTION' => 'pgsql',
        'DB_HOST' => (string) $db['host'],
        'DB_PORT' => (string) $db['port'],
        'DB_DATABASE' => (string) $db['database'],
        'DB_USERNAME' => (string) $db['username'],
        'DB_PASSWORD' => (string) $db['password'],
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'database',
        'MESSAGE_CHANNEL' => 'log',
        'MAIL_MAILER' => 'array',
        'BROADCAST_CONNECTION' => 'null',
        'BOOKING_ENABLED' => 'true',
        'BOOKING_PHONE_HASH_KEY' => 'test-booking-phone-hash-key',
        'BOOKING_MANAGE_TOKEN_KEY' => 'test-booking-manage-token-key-do-not-use',
        'BOOKING_IP_HASH_KEY' => 'test-booking-ip-hash-key-do-not-use',
        'PULSE_ENABLED' => 'false',
        'NIGHTWATCH_ENABLED' => 'false',
        'OPENAI_LOG_ENABLED' => 'false',
    ]);

    $processes = [];
    foreach ($jobs as $i => $job) {
        $job['env'] = array_merge($env, $job['env_overrides'] ?? []);
        $job['ready_file'] = "{$dir}/ready-{$i}";
        $job['gate_file'] = $gate;
        file_put_contents("{$dir}/job-{$i}.json", json_encode($job));

        $handle = proc_open(
            [PHP_BINARY, __DIR__.'/Support/worker.php', "{$dir}/job-{$i}.json"],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            dirname(__DIR__, 2),
            $env,
        );

        expect($handle)->not->toBeFalse();
        $processes[$i] = ['handle' => $handle, 'pipe' => $pipes[1]];
    }

    $deadline = microtime(true) + 90;
    while (count(glob("{$dir}/ready-*") ?: []) < count($jobs)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Workers did not boot in time.');
        }
        usleep(20_000);
    }

    touch($gate);

    if ($whileRunning !== null) {
        $whileRunning($processes);
    }

    $results = [];
    foreach ($processes as $i => $process) {
        $output = stream_get_contents($process['pipe']);
        fclose($process['pipe']);
        proc_close($process['handle']);

        if (preg_match('/^RESULT:(.*)$/m', (string) $output, $m) === 1) {
            $results[$i] = json_decode($m[1], true);
        } else {
            $results[$i] = ['status' => 'no_result', 'output' => $output];
        }
    }

    array_map('unlink', glob("{$dir}/*") ?: []);
    rmdir($dir);

    return array_values($results);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function concurrencyJob(User $therapist, TherapistLocation $location, string $date, string $phone, array $overrides = []): array
{
    static $n = 0;
    $n++;

    return array_merge([
        'therapist_id' => $therapist->id,
        'location_id' => $location->id,
        'date' => $date,
        'time' => '10:00',
        'patient_type' => 'new',
        'phone' => $phone,
        'idempotency_key' => 'concurrency-key-'.$n.'-'.bin2hex(random_bytes(4)),
        'ip' => '203.0.113.'.($n % 250 + 1),
        'sleep_ms' => CONCURRENCY_SLEEP_MS,
    ], $overrides);
}

/**
 * @param  list<array<string, mixed>>  $results
 * @return array<string, int>
 */
function concurrencyCounts(array $results): array
{
    $counts = array_count_values(array_map(fn (array $r): string => (string) $r['status'], $results));
    ksort($counts);

    return $counts;
}

function concurrencyPhone(int $i): string
{
    return '71 6'.str_pad((string) (10000 + $i), 5, '0', STR_PAD_LEFT);
}

/**
 * Holds (pending requests whose phone passed a code) plus appointments: what occupies capacity.
 */
function concurrencyOccupancy(User $therapist): int
{
    return BookingRequest::query()->where('therapist_id', $therapist->id)->where('status', BookingRequestStatus::Pending->value)->where('phone_verified', true)->count()
        + AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count();
}

// ─── Pending only ──────────────────────────────────────────────────────────

it('saves every racing new patient as pending when codes are off: unverified requests take no place (decision 1)', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);

    $results = concurrencyRun(array_map(fn (int $i) => concurrencyJob($therapist, $location, $date, concurrencyPhone($i)), range(1, 6)));

    expect(concurrencyCounts($results))->toBe(['pending' => 6])
        ->and(concurrencyOccupancy($therapist))->toBe(0);
});

it('creates exactly one held request for capacity 1 when six verified patients race (codes on)', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);

    $results = concurrencyRun(array_map(fn (int $i) => concurrencyJob($therapist, $location, $date, concurrencyPhone($i), ['otp' => true]), range(1, 6)));
    $counts = concurrencyCounts($results);

    expect($counts)->toBe(['pending' => 1, 'slot_unavailable' => 5])
        ->and(concurrencyOccupancy($therapist))->toBe(1);
});

it('creates exactly three held requests for capacity 3 when eight verified patients race (codes on)', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([3]);

    $results = concurrencyRun(array_map(fn (int $i) => concurrencyJob($therapist, $location, $date, concurrencyPhone($i), ['otp' => true]), range(1, 8)));
    $counts = concurrencyCounts($results);

    expect($counts)->toBe(['pending' => 3, 'slot_unavailable' => 5])
        ->and(concurrencyOccupancy($therapist))->toBe(3);
});

// ─── Direct confirm only ───────────────────────────────────────────────────

it('direct confirms exactly one appointment for capacity 1 when six returning patients race', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);

    $jobs = [];
    foreach (range(1, 6) as $i) {
        $patient = createRequestPatient($therapist, concurrencyPhone($i), 'Patient', 'Number'.$i);
        $jobs[] = concurrencyJob($therapist, $location, $date, concurrencyPhone($i), ['patient_type' => 'returning', 'file_number' => $patient->file_no]);
    }

    $counts = concurrencyCounts(concurrencyRun($jobs));

    expect($counts)->toBe(['confirmed' => 1, 'slot_unavailable' => 5])
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe(1)
        ->and(BookingRequest::query()->where('therapist_id', $therapist->id)->where('status', 'accepted')->count())->toBe(1)
        ->and(BookingRequest::query()->where('therapist_id', $therapist->id)->count())->toBe(1);
});

it('direct confirms exactly three appointments for capacity 3 when seven returning patients race', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([3]);

    $jobs = [];
    foreach (range(1, 7) as $i) {
        $patient = createRequestPatient($therapist, concurrencyPhone($i), 'Patient', 'Number'.$i);
        $jobs[] = concurrencyJob($therapist, $location, $date, concurrencyPhone($i), ['patient_type' => 'returning', 'file_number' => $patient->file_no]);
    }

    $counts = concurrencyCounts(concurrencyRun($jobs));

    expect($counts)->toBe(['confirmed' => 3, 'slot_unavailable' => 4])
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe(3)
        ->and(BookingRequest::query()->where('therapist_id', $therapist->id)->where('status', 'accepted')->count())->toBe(3);
});

// ─── Mixed ─────────────────────────────────────────────────────────────────

it('keeps holds plus confirmed appointments at exactly capacity 3 when both kinds race (codes on)', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([3]);

    $jobs = [];
    foreach (range(1, 4) as $i) {
        $patient = createRequestPatient($therapist, concurrencyPhone($i), 'Patient', 'Number'.$i);
        $jobs[] = concurrencyJob($therapist, $location, $date, concurrencyPhone($i), ['patient_type' => 'returning', 'file_number' => $patient->file_no, 'otp' => true]);
    }
    foreach (range(5, 8) as $i) {
        $jobs[] = concurrencyJob($therapist, $location, $date, concurrencyPhone($i), ['otp' => true]);
    }

    $counts = concurrencyCounts(concurrencyRun($jobs));

    expect(($counts['confirmed'] ?? 0) + ($counts['pending'] ?? 0))->toBe(3)
        ->and($counts['slot_unavailable'])->toBe(5)
        ->and(concurrencyOccupancy($therapist))->toBe(3);
});

// ─── Edge 45 ───────────────────────────────────────────────────────────────

it('confirms one of two returning patients racing for the last free place (edge 45)', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([2]);
    availabilityAppointment($therapist, $location, $date, '10:00');

    $jobs = [];
    foreach ([1, 2] as $i) {
        $patient = createRequestPatient($therapist, concurrencyPhone($i), 'Patient', 'Number'.$i);
        $jobs[] = concurrencyJob($therapist, $location, $date, concurrencyPhone($i), ['patient_type' => 'returning', 'file_number' => $patient->file_no]);
    }

    $counts = concurrencyCounts(concurrencyRun($jobs));

    expect($counts)->toBe(['confirmed' => 1, 'slot_unavailable' => 1])
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe(2);
});

// ─── Two locations ─────────────────────────────────────────────────────────

it('allows one booking in total across two locations at the same time, held and direct together (codes on)', function (): void {
    [$therapist, [$a, $b], $date] = concurrencySetUp([1, 1]);

    $jobs = [];
    foreach ([1, 2] as $i) {
        $patient = createRequestPatient($therapist, concurrencyPhone($i), 'Patient', 'Number'.$i);
        $jobs[] = concurrencyJob($therapist, $i === 1 ? $a : $b, $date, concurrencyPhone($i), ['patient_type' => 'returning', 'file_number' => $patient->file_no, 'otp' => true]);
    }
    foreach ([3, 4] as $i) {
        $jobs[] = concurrencyJob($therapist, $i === 3 ? $a : $b, $date, concurrencyPhone($i), ['otp' => true]);
    }

    $counts = concurrencyCounts(concurrencyRun($jobs));

    expect(($counts['confirmed'] ?? 0) + ($counts['pending'] ?? 0))->toBe(1)
        ->and($counts['slot_unavailable'])->toBe(3)
        ->and(concurrencyOccupancy($therapist))->toBe(1);
});

// ─── Limits ────────────────────────────────────────────────────────────────

/**
 * The workers share one cache through the booking test database, so the limit counters are
 * contested for real. Each worker also lowers the limit under test to one place.
 *
 * @param  array<string, mixed>  $config
 * @return array<string, mixed>
 */
function concurrencyLimitJob(User $therapist, TherapistLocation $location, string $date, string $phone, string $ip, array $config): array
{
    return concurrencyJob($therapist, $location, $date, $phone, [
        'ip' => $ip,
        'sleep_ms' => 0,
        'env_overrides' => ['CACHE_STORE' => 'database'],
        'config' => $config,
    ]);
}

it('lets only one of two simultaneous submits from one IP take the last place in the created per IP limit', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([3]);

    $jobs = array_map(
        fn (int $i) => concurrencyLimitJob($therapist, $location, $date, concurrencyPhone($i), '198.51.100.90', ['booking.submit_created_per_ip_per_day' => 1]),
        [1, 2],
    );

    expect(concurrencyCounts(concurrencyRun($jobs)))->toBe(['pending' => 1, 'rate_limited' => 1])
        ->and(BookingRequest::query()->where('therapist_id', $therapist->id)->count())->toBe(1);
});

it('lets only one of two simultaneous submits of one phone at two therapists take the last place in the created per phone limit', function (): void {
    [$a, [$locationA], $date] = concurrencySetUp([3]);
    [$b, [$locationB]] = concurrencySetUp([3]);
    $config = ['booking.submit_per_phone_per_day' => 1];

    $jobs = [
        concurrencyLimitJob($a, $locationA, $date, concurrencyPhone(7), '198.51.100.91', $config),
        concurrencyLimitJob($b, $locationB, $date, concurrencyPhone(7), '198.51.100.92', $config),
    ];

    // Nothing proved the number, so the loser hears what a sent request hears and creates nothing (B1).
    expect(concurrencyCounts(concurrencyRun($jobs)))->toBe(['daily_limit_disguised' => 1, 'pending' => 1])
        ->and(BookingRequest::query()->count())->toBe(1);
});

it('gives the place back when the winner ends without a request, so the next submit can take it', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([3]);
    $config = ['booking.submit_created_per_ip_per_day' => 1];

    // Both race for one place; the winner asks for a time that does not exist and creates nothing.
    $jobs = [
        array_merge(concurrencyLimitJob($therapist, $location, $date, concurrencyPhone(1), '198.51.100.93', $config), ['time' => '03:00']),
        array_merge(concurrencyLimitJob($therapist, $location, $date, concurrencyPhone(2), '198.51.100.93', $config), ['time' => '03:00']),
    ];
    $first = concurrencyCounts(concurrencyRun($jobs));

    expect($first)->toHaveKey('slot_unavailable');

    // Whatever raced, the place is free again once nobody holds it.
    $next = concurrencyRun([concurrencyLimitJob($therapist, $location, $date, concurrencyPhone(3), '198.51.100.93', $config)]);

    expect(concurrencyCounts($next))->toBe(['pending' => 1]);
});

// ─── Deterministic lock proof ──────────────────────────────────────────────

it('blocks a submit on the therapist lock until the holder commits', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);

    config(['database.connections.pgsql_booking_holder' => config('database.connections.pgsql')]);
    DB::purge('pgsql_booking_holder');
    $holder = DB::connection('pgsql_booking_holder');

    $holder->beginTransaction();
    $holder->statement("SELECT pg_advisory_xact_lock(hashtext('booking_therapist:' || ?::text))", [$therapist->id]);

    $observed = [];
    $results = concurrencyRun(
        [concurrencyJob($therapist, $location, $date, concurrencyPhone(1), ['sleep_ms' => 0])],
        function (array $processes) use ($holder, &$observed, $therapist): void {
            // Give the worker time to reach the lock, then look from the outside.
            usleep(2_500_000);

            $status = proc_get_status($processes[0]['handle']);
            $waiting = DB::selectOne(
                "SELECT count(*) AS n FROM pg_locks WHERE locktype = 'advisory' AND NOT granted"
            );

            $observed = [
                'still_running' => $status['running'],
                'waiting_on_advisory_lock' => (int) $waiting->n,
                'requests_while_held' => BookingRequest::query()->where('therapist_id', $therapist->id)->count(),
            ];

            $holder->commit();
        },
    );

    DB::purge('pgsql_booking_holder');

    expect($observed['still_running'])->toBeTrue()
        ->and($observed['waiting_on_advisory_lock'])->toBe(1)
        ->and($observed['requests_while_held'])->toBe(0)
        ->and($results[0]['status'])->toBe('pending')
        ->and(BookingRequest::query()->where('therapist_id', $therapist->id)->count())->toBe(1);
});

// ─── Nothing escapes a rolled back confirm ─────────────────────────────────

it('pushes no job when a direct confirm rolls back, and pushes jobs only after a real commit', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([2]);
    $failing = createRequestPatient($therapist, concurrencyPhone(1), 'Patient', 'Failing');
    $working = createRequestPatient($therapist, concurrencyPhone(2), 'Patient', 'Working');

    $failed = concurrencyRun([concurrencyJob($therapist, $location, $date, concurrencyPhone(1), [
        'patient_type' => 'returning', 'file_number' => $failing->file_no, 'fail_insert' => true, 'sleep_ms' => 0,
    ])]);

    expect($failed[0]['status'])->toBe('exception')
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);

    // Control: the same path with a commit does queue jobs, so the zero above means something.
    $ok = concurrencyRun([concurrencyJob($therapist, $location, $date, concurrencyPhone(2), [
        'patient_type' => 'returning', 'file_number' => $working->file_no, 'sleep_ms' => 0,
    ])]);

    expect($ok[0]['status'])->toBe('confirmed')
        ->and(DB::table('jobs')->count())->toBeGreaterThan(0);
});

// ─── Therapist decisions racing (edges 5 and 6) ────────────────────────────

/**
 * A committed pending request, made through the real action in this process.
 */
function concurrencyPendingRequest(User $therapist, TherapistLocation $location, string $date, string $phone): BookingRequest
{
    $worker = concurrencyRun([concurrencyJob($therapist, $location, $date, $phone, ['sleep_ms' => 0])]);
    expect($worker[0]['status'])->toBe('pending');

    return BookingRequest::query()->findOrFail($worker[0]['request_id']);
}

it('lets exactly one of several parallel accepts win and creates one appointment and one patient', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);
    $request = concurrencyPendingRequest($therapist, $location, $date, concurrencyPhone(1));

    $jobs = array_map(fn () => ['mode' => 'accept', 'therapist_id' => $therapist->id, 'request_id' => $request->id, 'sleep_ms' => 0], range(1, 4));
    $counts = concurrencyCounts(concurrencyRun($jobs));

    expect($counts)->toBe(['accepted' => 1, 'already_handled' => 3])
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe(1)
        ->and(App\Domains\Patients\Models\Patient::query()->where('therapist_id', $therapist->id)->count())->toBe(1)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Accepted);
});

it('lets exactly one of an accept and a reject on the same request win', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);
    $request = concurrencyPendingRequest($therapist, $location, $date, concurrencyPhone(1));

    $results = concurrencyRun([
        ['mode' => 'accept', 'therapist_id' => $therapist->id, 'request_id' => $request->id, 'sleep_ms' => 0],
        ['mode' => 'reject', 'therapist_id' => $therapist->id, 'request_id' => $request->id, 'sleep_ms' => 0],
    ]);
    $statuses = array_column($results, 'status');
    sort($statuses);

    $accepted = in_array('accepted', $statuses, true);

    expect($statuses)->toBeIn([['accepted', 'skipped'], ['already_handled', 'rejected']])
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe($accepted ? 1 : 0)
        ->and($request->refresh()->status)->toBe($accepted ? BookingRequestStatus::Accepted : BookingRequestStatus::Rejected);
});

it('never fills a slot past capacity when an accept races verified submits for the same place', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);
    $request = concurrencyPendingRequest($therapist, $location, $date, concurrencyPhone(1));

    $results = concurrencyRun([
        ['mode' => 'accept', 'therapist_id' => $therapist->id, 'request_id' => $request->id, 'sleep_ms' => 0],
        concurrencyJob($therapist, $location, $date, concurrencyPhone(2), ['otp' => true]),
        concurrencyJob($therapist, $location, $date, concurrencyPhone(3), ['otp' => true]),
    ]);
    $counts = concurrencyCounts($results);

    // Whoever takes the lock first wins the one place: the accept, or one held request.
    expect(($counts['accepted'] ?? 0) + ($counts['pending'] ?? 0))->toBe(1)
        ->and(concurrencyOccupancy($therapist))->toBe(1);
});

it('accepts exactly capacity of several pending requests for the same time when accepts race (edges 52, 53)', function (int $capacity): void {
    [$therapist, [$location], $date] = concurrencySetUp([$capacity]);
    $requests = array_map(fn (int $i) => concurrencyPendingRequest($therapist, $location, $date, concurrencyPhone($i)), range(1, $capacity + 2));

    $jobs = array_map(fn (BookingRequest $r) => ['mode' => 'accept', 'therapist_id' => $therapist->id, 'request_id' => $r->id, 'sleep_ms' => CONCURRENCY_SLEEP_MS], $requests);

    expect(concurrencyCounts(concurrencyRun($jobs)))->toBe(['accepted' => $capacity, 'slot_full' => 2])
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe($capacity);
})->with([1, 3]);

// ─── Expiry racing the decisions (A5, edge 6) ──────────────────────────────

/**
 * A committed pending request whose expiry has passed, as if the sweep had not reached it yet.
 */
function concurrencyRanOutRequest(User $therapist, TherapistLocation $location, string $date, string $phone): BookingRequest
{
    $request = concurrencyPendingRequest($therapist, $location, $date, $phone);
    DB::table('booking_requests')->where('id', $request->id)->update(['expires_at' => now()->subMinute()]);

    return $request->refresh();
}

function concurrencyAudits(BookingRequest $request, string $action): int
{
    return App\Core\Audit\Models\AuditLog::query()->where('entity_type', 'booking_request')->where('entity_id', $request->id)->where('action', $action)->count();
}

it('expires a ran out request exactly once when the sweep races a reject, and never rejects it', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);
    $request = concurrencyRanOutRequest($therapist, $location, $date, concurrencyPhone(1));

    [$sweep, $reject] = concurrencyRun([
        ['mode' => 'expire', 'sleep_ms' => 0],
        ['mode' => 'reject', 'therapist_id' => $therapist->id, 'request_id' => $request->id, 'sleep_ms' => 0],
    ]);

    // Whoever takes the lock first expires it; the other finds it already closed.
    expect([$sweep['status'], $reject['status']])->toBeIn([['expired', 'skipped'], ['nothing', 'expired']])
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Expired)
        ->and($request->decided_at?->equalTo($request->expires_at))->toBeTrue()
        ->and(concurrencyAudits($request, 'booking_request.expired'))->toBe(1)
        ->and(concurrencyAudits($request, 'booking_request.rejected'))->toBe(0);
});

it('expires a ran out request exactly once when the sweep races a patient cancel, and never cancels it', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);
    $request = concurrencyRanOutRequest($therapist, $location, $date, concurrencyPhone(1));
    $token = app(App\Domains\Booking\Services\BookingTokenService::class)->forRequest($request->uuid);

    [$sweep, $cancel] = concurrencyRun([
        ['mode' => 'expire', 'sleep_ms' => 0],
        ['mode' => 'cancel_request', 'token' => $token, 'sleep_ms' => 0],
    ]);

    // The patient's answer is "expired" either way: closed by the cancel itself, or by the sweep first.
    expect($cancel['status'])->toBe('expired')
        ->and($sweep['status'])->toBeIn(['expired', 'nothing'])
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Expired)
        ->and(concurrencyAudits($request, 'booking_request.expired'))->toBe(1)
        ->and(concurrencyAudits($request, 'booking_request.cancelled_by_patient'))->toBe(0);
});

it('expires a ran out request exactly once when the sweep races an accept, and books nothing', function (): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);
    $request = concurrencyRanOutRequest($therapist, $location, $date, concurrencyPhone(1));

    [$sweep, $accept] = concurrencyRun([
        ['mode' => 'expire', 'sleep_ms' => 0],
        ['mode' => 'accept', 'therapist_id' => $therapist->id, 'request_id' => $request->id, 'sleep_ms' => 0],
    ]);

    expect([$sweep['status'], $accept['status']])->toBeIn([['expired', 'already_handled'], ['nothing', 'expired']])
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Expired)
        ->and(concurrencyAudits($request, 'booking_request.expired'))->toBe(1)
        ->and(concurrencyAudits($request, 'booking_request.accepted'))->toBe(0)
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe(0)
        ->and(App\Domains\Patients\Models\Patient::query()->where('therapist_id', $therapist->id)->count())->toBe(0);
});

// ─── Racing submits in one session (A11, edge 2) ───────────────────────────

it('answers every racing submit of one session with the one booking and its one manage link', function (string $type): void {
    [$therapist, [$location], $date] = concurrencySetUp([1]);
    $overrides = ['idempotency_key' => 'one-session-'.bin2hex(random_bytes(4)), 'ip' => '198.51.100.7'];

    if ($type === 'returning') {
        $patient = createRequestPatient($therapist, concurrencyPhone(1), 'Patient', 'One');
        $overrides += ['patient_type' => 'returning', 'file_number' => $patient->file_no];
    }

    $results = concurrencyRun(array_map(fn () => concurrencyJob($therapist, $location, $date, concurrencyPhone(1), $overrides), range(1, 4)));
    $request = BookingRequest::query()->where('therapist_id', $therapist->id)->sole();
    $tokens = array_values(array_unique(array_column($results, 'token')));

    expect(concurrencyCounts($results))->toBe([$type === 'returning' ? 'confirmed' : 'pending' => 1, 'replayed' => 3])
        ->and(array_values(array_unique(array_column($results, 'request_id'))))->toBe([$request->id])
        ->and($tokens)->toHaveCount(1)
        ->and(hash('sha256', (string) $tokens[0]))->toBe($request->manage_token_hash)
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe($type === 'returning' ? 1 : 0);
})->with(['new', 'returning']);
