<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Interface\Services\IBookingLockService;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Spec 11.1.1: `SELECT pg_advisory_xact_lock(hashtext('booking_therapist:' || :id))`.
 *
 * The key is built in SQL, never in PHP, with the id as a bound parameter, the
 * same convention as PatientFileNoRepository. Scope is the therapist, not the
 * location, because the engine counts busy time across locations (spec 6.1.7).
 * The lock is transaction level, so commit or rollback releases it and there is
 * no unlock to forget.
 *
 * Isolation is READ COMMITTED: every statement after the lock sees what the
 * previous holder committed, which is why the lock has to come before any read
 * that feeds the decision.
 */
final class BookingLockService implements IBookingLockService
{
    public function acquireForTherapist(int $therapistId): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('The booking lock must be taken inside a transaction.');
        }

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("SELECT pg_advisory_xact_lock(hashtext('booking_therapist:' || ?::text))", [$therapistId]);
    }

    public function assertHeldForTherapist(int $therapistId): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Booking confirm must run inside the transaction that holds the therapist lock.');
        }

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // pg_advisory_xact_lock(bigint) shows up in pg_locks split into classid (high 32 bits)
        // and objid (low 32 bits) with objsubid 1. hashtext() is int4, widened to bigint.
        $held = DB::selectOne(
            <<<'SQL'
            SELECT EXISTS (
                SELECT 1 FROM pg_locks l,
                     (SELECT hashtext('booking_therapist:' || ?::text)::bigint AS k) key
                WHERE l.locktype = 'advisory'
                  AND l.pid = pg_backend_pid()
                  AND l.granted
                  AND l.objsubid = 1
                  AND l.classid::bigint = ((key.k >> 32) & 4294967295)
                  AND l.objid::bigint = (key.k & 4294967295)
            ) AS held
            SQL,
            [$therapistId],
        );

        if (! filter_var($held->held ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new LogicException('The booking lock for this therapist is not held. Take it before confirming.');
        }
    }
}
