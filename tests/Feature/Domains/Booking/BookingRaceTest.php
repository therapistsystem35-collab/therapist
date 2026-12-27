<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\AnswerTimeProposalAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\Actions\ProposeBookingTimeAction;
use App\Domains\Booking\Actions\SendBookingTimeProposalAction;
use App\Domains\Booking\Actions\WithdrawTimeProposalAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use App\Domains\Booking\DTO\CreateBookingRequestResult as Created;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\DTO\TimeProposalResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus as Status;
use App\Domains\Booking\Events\BookingRequestExpired;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
|--------------------------------------------------------------------------
| Race tests: real parallel processes (S59 to S64, direct confirm, D02)
|--------------------------------------------------------------------------
|
| RefreshDatabase wraps a test in a transaction other processes cannot see, so each test commits its
| fixtures and afterEach empties every table that was empty when the test began (this database is
| the dedicated test one). The racers are pcntl_fork children: each gets its own PDO, waits at a
| file barrier until all are ready, then calls the real Action. The parent asserts on committed rows.
| Every scenario runs 20 times with fresh fixtures.
*/

const RACE_RUNS = 20;

const RACE_DATE = '2026-11-05';

const RACE_TIME = '11:30';

/** Names of the public tables that hold at least one row. */
function raceFilledTables(): array
{
    $names = array_map(fn ($row) => $row->tablename, DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'"));
    $probe = implode(' UNION ALL ', array_map(fn (string $t) => "(SELECT '{$t}' AS t FROM \"{$t}\" LIMIT 1)", $names));

    return array_map(fn ($row) => $row->t, DB::select($probe));
}

beforeEach(function (): void {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('pcntl is not available.');
    }

    // Nothing is sent or queued for real; children inherit the fakes.
    Queue::fake();
    Mail::fake();

    // Tables that hold rows now (seeded by migrations) are never emptied afterwards.
    $GLOBALS['raceKeep'] = raceFilledTables();
});

/**
 * Runs the scenario RACE_RUNS times, each with fresh fixtures: it commits them, races, and the rows are
 * deleted again before the next run (row triggers off for the delete, so the FK order does not matter).
 *
 * @param  Closure(int): void  $scenario
 */
function raceRepeat(Closure $scenario): void
{
    // The test's own wrapping transaction would hide the fixtures from the children.
    while (DB::transactionLevel() > 0) {
        DB::commit();
    }

    foreach (range(1, RACE_RUNS) as $run) {
        Cache::flush();
        DB::beginTransaction();

        try {
            $scenario($run);
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            $tables = array_diff(raceFilledTables(), $GLOBALS['raceKeep'] ?? [], ['migrations']);

            DB::transaction(function () use ($tables): void {
                DB::statement('SET LOCAL session_replication_role = replica');
                foreach ($tables as $table) {
                    DB::statement('DELETE FROM "'.$table.'"');
                }
            });
        }
    }
}

/** The fixtures become visible to the children. */
function raceCommit(): void
{
    DB::commit();
}

/**
 * Runs each closure in its own forked process, started together at a file barrier. A closure returns
 * a string; the result is that string, or "ERROR: ..." when it threw.
 *
 * @param  list<Closure(): string>  $jobs
 * @return list<string>
 */
function raceRun(array $jobs): array
{
    $dir = sys_get_temp_dir().'/booking-race-'.bin2hex(random_bytes(6));
    mkdir($dir);
    $count = count($jobs);
    $pids = [];

    foreach (array_values($jobs) as $index => $job) {
        $pid = pcntl_fork();

        if ($pid === -1) {
            throw new RuntimeException('fork failed');
        }

        if ($pid === 0) {
            try {
                raceOwnConnection();
                touch("{$dir}/ready.{$index}");
                $deadline = microtime(true) + 30;

                while (count(glob("{$dir}/ready.*")) < $count) {
                    if (microtime(true) > $deadline) {
                        throw new RuntimeException('barrier timeout');
                    }
                    usleep(100);
                }

                $out = $job();
            } catch (Throwable $e) {
                $out = 'ERROR: '.$e::class.': '.$e->getMessage();
            }

            file_put_contents("{$dir}/result.{$index}", $out);
            // No destructors: they would close the connection the parent still uses.
            posix_kill(posix_getpid(), SIGKILL);
            exit(0);
        }

        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    $results = [];
    foreach (array_keys($pids) as $index) {
        $results[] = is_file("{$dir}/result.{$index}") ? (string) file_get_contents("{$dir}/result.{$index}") : 'ERROR: no result';
    }

    array_map('unlink', glob("{$dir}/*") ?: []);
    rmdir($dir);

    return $results;
}

/** A new database connection for this process; the inherited socket belongs to the parent and is never closed here. */
function raceOwnConnection(): void
{
    static $inherited = [];

    $connection = DB::connection();
    $inherited[] = $connection->getRawPdo();
    $inherited[] = $connection->getRawReadPdo();
    $connection->setPdo(null);
    $connection->setReadPdo(null);
    $connection->reconnect();
}

/** A new patient's pending request, made through the public action, with the clock fixed on Monday 2 Nov 10:00. */
function raceSetUp(array $settings = [], array $capacities = [1]): array
{
    [$therapist, $locations] = acceptSetUp($settings, $capacities);
    config()->set('booking.patient_updates', false);

    return [$therapist, $locations[0]];
}

function racePending(User $therapist, TherapistLocation $location, string $phone = '71 123 456', string $startTime = '10:00'): BookingRequest
{
    return acceptPending($therapist, $location, $phone, 'Rami Khoury', ['verified' => true, 'startTime' => $startTime]);
}

/** A proposal the patient already received and can answer. */
function raceSentProposal(BookingRequest $request): void
{
    expect(app(ProposeBookingTimeAction::class)->execute($request->id, RACE_DATE, RACE_TIME)->status)->toBe(R::PROPOSED);
    test()->travel((int) config('booking.proposal_send_delay_minutes'))->minutes();
    app(SendBookingTimeProposalAction::class)->execute($request->id, (int) $request->refresh()->proposal_version);
    expect($request->refresh()->proposals_sent)->toBe(1);
}

function raceToken(BookingRequest $request): string
{
    return app(BookingTokenService::class)->forRequest((string) $request->uuid);
}

function raceSlotFree(User $therapist, TherapistLocation $location, string $date, string $time): bool
{
    return app(IAvailabilityService::class)->isSlotAvailable(new SlotQueryData($therapist->id, $location->id, $date, BookingPatientType::New), $time);
}

function raceAudits(string $action, ?int $requestId = null): int
{
    return AuditLog::query()->where('action', $action)->when($requestId !== null, fn ($q) => $q->where('entity_id', $requestId))->count();
}

/** Open requests hold their slot, so this is what is held now. */
function raceOpen(): int
{
    return BookingRequest::query()->whereIn('status', Status::openValues())->count();
}

// ─── S59: therapist edits the time while the patient cancels ───────────────

it('S59 ends consistent when the therapist edits the time while the patient cancels', fn () => raceRepeat(function (int $run): void {
    [$therapist, $location] = raceSetUp();
    $request = racePending($therapist, $location);
    $token = raceToken($request);
    raceCommit();

    [$propose, $cancel] = raceRun([
        fn () => app(ProposeBookingTimeAction::class)->execute($request->id, RACE_DATE, RACE_TIME)->status,
        fn () => app(CancelBookingRequestByPatientAction::class)->execute($token)->status,
    ]);

    $request->refresh();

    expect($propose.$cancel)->not->toContain('ERROR');

    if ($request->status === Status::CancelledByPatient) {
        // Cancelled: nothing is held, neither the time asked for nor the proposed one.
        expect($cancel)->toBe(ManageCancelResult::CANCELLED)
            ->and(raceOpen())->toBe(0)
            ->and(raceSlotFree($therapist, $location, '2026-11-04', '10:00'))->toBeTrue()
            ->and(raceSlotFree($therapist, $location, RACE_DATE, RACE_TIME))->toBeTrue()
            ->and(raceAudits('booking_request.cancelled_by_patient'))->toBe(1);
    } else {
        // Proposed and the patient's cancel refused: only the proposed slot is held.
        expect($request->status)->toBe(Status::TimeProposed)
            ->and($cancel)->not->toBe(ManageCancelResult::CANCELLED)
            ->and(raceOpen())->toBe(1)
            ->and(raceSlotFree($therapist, $location, RACE_DATE, RACE_TIME))->toBeFalse()
            ->and(raceSlotFree($therapist, $location, '2026-11-04', '10:00'))->toBeTrue();
    }
}));

// ─── S60: patient confirms at the expiry boundary ──────────────────────────

it('S60 lets exactly one of confirm and the expiry job win', fn () => raceRepeat(function (int $run): void {
    [$therapist, $location] = raceSetUp();
    $request = racePending($therapist, $location);
    raceSentProposal($request);
    $token = raceToken($request);
    $version = (int) $request->refresh()->proposals_sent;

    // Odd runs: due for both sides. Even runs: the sweep's clock is past the expiry, the patient's is not.
    if ($run % 2 === 1) {
        $request->forceFill(['expires_at' => now()])->save();
    }
    $sweepAt = CarbonImmutable::instance($request->refresh()->expires_at)->addMinute();
    raceCommit();

    [$confirm, $sweep] = raceRun([
        fn () => app(AnswerTimeProposalAction::class)->execute($token, true, $version)->status,
        fn () => json_encode(app(ExpireBookingRequestsAction::class)->execute($sweepAt)),
    ]);

    $request->refresh();
    $appointments = AppointmentSchedule::query()->count();

    expect($confirm.$sweep)->not->toContain('ERROR');

    if ($request->status === Status::Accepted) {
        expect($confirm)->toBe(R::CONFIRMED)
            ->and($appointments)->toBe(1)
            ->and(raceAudits('booking_request.proposal_expired'))->toBe(0);
    } else {
        expect($request->status)->toBe(Status::Expired)
            ->and($confirm)->toBe(R::EXPIRED)
            ->and($appointments)->toBe(0)
            ->and(raceAudits('booking_request.proposal_confirmed'))->toBe(0)
            ->and(raceAudits('booking_request.proposal_expired'))->toBe(1);
    }
}));

// ─── S61: patient confirms while the therapist cancels the proposal ────────

it('S61 gives one outcome when the patient confirms while the therapist cancels the proposal', fn () => raceRepeat(function (int $run): void {
    [$therapist, $location] = raceSetUp();
    $request = racePending($therapist, $location);
    raceSentProposal($request);
    $token = raceToken($request);
    $version = (int) $request->refresh()->proposals_sent;
    raceCommit();

    [$confirm, $withdraw] = raceRun([
        fn () => app(AnswerTimeProposalAction::class)->execute($token, true, $version)->status,
        fn () => app(WithdrawTimeProposalAction::class)->execute($request->id)->status,
    ]);

    $request->refresh();

    expect($confirm.$withdraw)->not->toContain('ERROR');

    if ($request->status === Status::Accepted) {
        expect($confirm)->toBe(R::CONFIRMED)
            ->and($withdraw)->not->toBe(R::WITHDRAWN)
            ->and(AppointmentSchedule::query()->count())->toBe(1);
    } else {
        // Back to pending holding the original time again; the proposed one is free.
        expect($request->status)->toBe(Status::Pending)
            ->and($withdraw)->toBe(R::WITHDRAWN)
            ->and($confirm)->not->toBe(R::CONFIRMED)
            ->and(AppointmentSchedule::query()->count())->toBe(0)
            ->and(raceSlotFree($therapist, $location, '2026-11-04', '10:00'))->toBeFalse()
            ->and(raceSlotFree($therapist, $location, RACE_DATE, RACE_TIME))->toBeTrue();
    }
}));

// ─── S62: two patients race for the original slot a proposal freed ─────────

it('S62 lets at most one of two patients take the slot a proposal freed', fn () => raceRepeat(function (int $run): void {
    [$therapist, $location] = raceSetUp();
    $request = racePending($therapist, $location);
    expect(app(ProposeBookingTimeAction::class)->execute($request->id, RACE_DATE, RACE_TIME)->status)->toBe(R::PROPOSED);
    raceCommit();

    $book = fn (string $phone, string $name) => function () use ($therapist, $location, $phone, $name): string {
        createRequestPhone($therapist, $phone);

        return createRequestSubmit($therapist, $location, ['fullName' => $name, 'verified' => true])->status;
    };

    $results = raceRun([$book('70 222 333', 'Sara Aoun'), $book('71 444 555', 'Omar Haddad')]);

    $holding = BookingRequest::query()->where('id', '!=', $request->id)->whereIn('status', Status::openValues())->count();

    expect(implode(',', $results))->not->toContain('ERROR')
        ->and(array_count_values($results)[Created::PENDING] ?? 0)->toBe(1)
        ->and($holding)->toBe(1);
}));

// ─── S63: accept while the therapist edits the time ────────────────────────

it('S63 never leaves an accepted appointment with an open proposal', fn () => raceRepeat(function (int $run): void {
    [$therapist, $location] = raceSetUp();
    $request = racePending($therapist, $location);
    raceCommit();

    [$accept, $propose] = raceRun([
        fn () => app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id))->status,
        fn () => app(ProposeBookingTimeAction::class)->execute($request->id, RACE_DATE, RACE_TIME)->status,
    ]);

    $request->refresh();

    expect($accept.$propose)->not->toContain('ERROR');

    if ($request->status === Status::Accepted) {
        expect($accept)->toBe(AcceptBookingRequestResult::ACCEPTED)
            ->and($propose)->not->toBe(R::PROPOSED)
            ->and($request->proposed_date)->toBeNull()
            ->and(AppointmentSchedule::query()->count())->toBe(1);
    } else {
        expect($request->status)->toBe(Status::TimeProposed)
            ->and($propose)->toBe(R::PROPOSED)
            ->and($accept)->not->toBe(AcceptBookingRequestResult::ACCEPTED)
            ->and(AppointmentSchedule::query()->count())->toBe(0);
    }
}));

// ─── S64: two expiry jobs at once ──────────────────────────────────────────

it('S64 expires each request once when two expiry jobs run at once', fn () => raceRepeat(function (int $run): void {
    [$therapist, $location] = raceSetUp();
    $ids = [
        racePending($therapist, $location, '71 123 456', '10:00')->id,
        racePending($therapist, $location, '70 222 333', '12:00')->id,
        racePending($therapist, $location, '71 444 555', '14:00')->id,
    ];
    BookingRequest::query()->whereIn('id', $ids)->update(['expires_at' => now()->subMinute()]);
    $log = sys_get_temp_dir().'/booking-race-events-'.bin2hex(random_bytes(6));
    raceCommit();

    $sweep = function () use ($log): string {
        Event::listen(BookingRequestExpired::class, fn (BookingRequestExpired $e) => file_put_contents($log, $e->bookingRequestId."\n", FILE_APPEND | LOCK_EX));

        return json_encode(app(ExpireBookingRequestsAction::class)->execute());
    };

    $results = raceRun([$sweep, $sweep]);
    $told = is_file($log) ? array_filter(explode("\n", (string) file_get_contents($log))) : [];
    @unlink($log);

    expect(implode(',', $results))->not->toContain('ERROR')
        ->and(array_sum(array_map(fn ($r) => json_decode($r, true)['expired'], $results)))->toBe(3)
        ->and(BookingRequest::query()->whereIn('id', $ids)->where('status', Status::Expired->value)->count())->toBe(3)
        ->and(raceAudits('booking_request.expired'))->toBe(3)
        ->and(array_count_values($told))->toBe(array_fill_keys(array_map('strval', $ids), 1))
        ->and(DB::table('outbound_messages')->count())->toBe(0);
}));

// ─── Returning patients: the last slot ─────────────────────────────────────

it('confirms only one of two returning patients who book the last slot at once', fn () => raceRepeat(function (int $run): void {
    [$therapist, $location] = raceSetUp();
    $patients = [
        ['71 123 456', createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser')],
        ['70 222 333', createRequestPatient($therapist, '70 222 333', 'Sara', 'Aoun')],
    ];
    $codes = array_map(fn (array $p) => bookingCodeFor($p[1]), $patients);
    raceCommit();

    $book = fn (int $i) => function () use ($therapist, $location, $patients, $codes, $i): string {
        createRequestPhone($therapist, $patients[$i][0]);

        return createRequestSubmit($therapist, $location, [
            'patientType' => BookingPatientType::Returning,
            'bookingCode' => $codes[$i],
            'patientId' => $patients[$i][1]->id,
            'fullName' => null,
        ])->status;
    };

    $results = raceRun([$book(0), $book(1)]);

    expect(implode(',', $results))->not->toContain('ERROR')
        ->and(array_count_values($results)[Created::CONFIRMED] ?? 0)->toBe(1)
        ->and(AppointmentSchedule::query()->count())->toBe(1);
}));

// ─── D02: two portal submits at the upcoming limit ─────────────────────────

it('D02 keeps the upcoming limit when two portal submits run at once', fn () => raceRepeat(function (int $run): void {
    [$therapist, $location] = raceSetUp(['max_upcoming_per_phone' => 2], [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);

    createRequestPhone($therapist, '71 123 456');
    expect(createRequestSubmit($therapist, $location, [
        'patientType' => BookingPatientType::Returning,
        'bookingCode' => bookingCodeFor($patient),
        'fullName' => null,
        'startTime' => '10:00',
    ])->status)->toBe(Created::CONFIRMED);
    raceCommit();

    $portal = fn (string $time) => fn () => app(CreateBookingRequestAction::class)->executeForPortal(createRequestData($therapist, $location, [
        'patientType' => BookingPatientType::Returning,
        'patientId' => $patient->id,
        'fullName' => null,
        'startTime' => $time,
        'ip' => '127.0.0.1',
    ]), $viewer)->status;

    $results = raceRun([$portal('12:00'), $portal('14:00')]);

    expect(implode(',', $results))->not->toContain('ERROR')
        ->and(array_count_values($results)[Created::CONFIRMED] ?? 0)->toBe(1)
        ->and(array_count_values($results)[Created::UPCOMING_LIMIT] ?? 0)->toBe(1)
        ->and(AppointmentSchedule::query()->count())->toBe(2);
}));
