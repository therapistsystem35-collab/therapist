<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Core\Support\RealtimeBroadcast;
use App\Domains\Appointments\Events\TherapistCalendarUpdated;
use Illuminate\Support\Facades\DB;

/** Bumps the therapist calendar Echo channel after a mutating write commits. */
final class CalendarRealtime
{
    public static function bump(int $therapistId): void
    {
        $dispatch = static function () use ($therapistId): void {
            // Runs after the commit: a Reverb outage must not turn the saved write into a 500 (and a retried duplicate).
            RealtimeBroadcast::fire(new TherapistCalendarUpdated($therapistId));
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($dispatch);

            return;
        }

        $dispatch();
    }
}
