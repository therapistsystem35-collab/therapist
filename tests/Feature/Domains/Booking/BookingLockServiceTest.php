<?php

declare(strict_types=1);

use App\Domains\Booking\DTO\BookingConfirmationInput;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Services\BookingConfirmationService;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingTokenService;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Same technique as PatientFileNoGenerationTest: RefreshDatabase wraps the default
 * connection, so lock proof uses separate named connections.
 */
function lockProbeConnection(string $name): Connection
{
    config(["database.connections.{$name}" => config('database.connections.pgsql')]);
    DB::purge($name);

    return DB::connection($name);
}

function lockTry(Connection $connection, int $therapistId): bool
{
    $row = $connection->selectOne("SELECT pg_try_advisory_xact_lock(hashtext('booking_therapist:' || ?::text)) AS acquired", [$therapistId]);

    return filter_var($row->acquired, FILTER_VALIDATE_BOOLEAN);
}

it('takes the therapist lock so a second session cannot', function (): void {
    $lock = app(BookingLockService::class);
    $probe = lockProbeConnection('pgsql_booking_probe');

    DB::transaction(function () use ($lock, $probe): void {
        $lock->acquireForTherapist(42);

        $probe->beginTransaction();
        expect(lockTry($probe, 42))->toBeFalse()
            ->and(lockTry($probe, 43))->toBeTrue();
        $probe->rollBack();
    });

    DB::purge('pgsql_booking_probe');
});

it('releases nothing early: a second session can lock a different therapist at the same time', function (): void {
    $lock = app(BookingLockService::class);
    $probe = lockProbeConnection('pgsql_booking_probe');

    DB::transaction(function () use ($lock, $probe): void {
        $lock->acquireForTherapist(7);
        $probe->beginTransaction();
        expect(lockTry($probe, 8))->toBeTrue();
        $probe->rollBack();
    });

    DB::purge('pgsql_booking_probe');
});

it('refuses to take the lock outside a transaction', function (): void {
    // RefreshDatabase holds an outer transaction, so unwind it for this one assertion.
    $level = DB::transactionLevel();
    for ($i = 0; $i < $level; $i++) {
        DB::rollBack();
    }

    try {
        expect(fn () => app(BookingLockService::class)->acquireForTherapist(1))->toThrow(LogicException::class);
    } finally {
        for ($i = 0; $i < $level; $i++) {
            DB::beginTransaction();
        }
    }
});

it('proves from pg_locks whether this session holds the lock', function (): void {
    $lock = app(BookingLockService::class);

    DB::transaction(function () use ($lock): void {
        expect(fn () => $lock->assertHeldForTherapist(9001))->toThrow(LogicException::class);

        $lock->acquireForTherapist(9001);

        $lock->assertHeldForTherapist(9001);

        // A different therapist's lock is not the same lock.
        expect(fn () => $lock->assertHeldForTherapist(9002))->toThrow(LogicException::class);
    });
});

it('does not mistake a lock held by another session for its own', function (): void {
    $lock = app(BookingLockService::class);
    $holder = lockProbeConnection('pgsql_booking_holder');

    $holder->beginTransaction();
    expect(lockTry($holder, 5150))->toBeTrue();

    DB::transaction(function () use ($lock): void {
        expect(fn () => $lock->assertHeldForTherapist(5150))->toThrow(LogicException::class);
    });

    $holder->rollBack();
    DB::purge('pgsql_booking_holder');
});

it('derives 48 character url safe tokens and hashes them with sha256', function (): void {
    $tokens = app(BookingTokenService::class);
    $seen = [];

    for ($i = 0; $i < 50; $i++) {
        $token = $tokens->forRequest((string) Str::uuid());
        expect($token)->toMatch('/^[A-Za-z0-9_-]{48}$/')->and($tokens->hash($token))->toBe(hash('sha256', $token));
        $seen[$token] = true;
    }

    expect($seen)->toHaveCount(50);
});

it('refuses direct confirm that does not hold the lock', function (): void {
    config()->set('booking.enabled', true);
    config()->set('booking.phone_hash_key', 'test-booking-phone-hash-key');
    $input = new BookingConfirmationInput(
        therapistId: 12345, therapistLocationId: 1, date: '2026-11-04', startTime: '10:00',
        patientType: BookingPatientType::Returning, patientId: 1, durationMin: 45,
        phoneHash: str_repeat('a', 64), phoneE164: '+96171123456', phoneOwnerUserId: null, ipHash: str_repeat('b', 64),
        storedIdempotencyKey: str_repeat('c', 64), manageTokenHash: str_repeat('d', 64), consent: true,
    );

    expect(fn () => DB::transaction(fn () => app(BookingConfirmationService::class)->confirm($input)))
        ->toThrow(LogicException::class, 'lock');
});

it('refuses the accept update path when the therapist lock is not held', function (): void {
    $input = new BookingConfirmationInput(
        therapistId: 12345, therapistLocationId: 1, date: '2026-11-04', startTime: '10:00',
        patientType: BookingPatientType::Returning, patientId: 1, durationMin: 45,
        phoneHash: str_repeat('a', 64), phoneE164: '+96171123456', phoneOwnerUserId: null, ipHash: str_repeat('b', 64),
        storedIdempotencyKey: str_repeat('c', 64), manageTokenHash: str_repeat('d', 64), consent: true,
        existingRequestId: 77,
    );

    expect(fn () => DB::transaction(fn () => app(BookingConfirmationService::class)->confirm($input)))
        ->toThrow(LogicException::class, 'lock');
});
