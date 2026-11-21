<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Every write to the WhatsApp reminder log goes through here. The log is best effort: a failure is
 * reported to system_errors and swallowed, so it never reaches the send path, never makes a job
 * retry and so never sends a reminder twice.
 */
final class ReminderMessageLogGuard
{
    /**
     * @template T
     *
     * @param  callable(): T  $write
     * @return T|null
     */
    public static function attempt(string $step, callable $write): mixed
    {
        try {
            // Its own transaction (a savepoint inside the caller's), so a failed write cannot
            // leave a Postgres transaction aborted under the send path.
            return DB::transaction(static fn (): mixed => $write());
        } catch (Throwable $e) {
            try {
                SystemErrorReporter::report('whatsapp.reminder_log_failed', 'warning', [
                    'step' => $step,
                    'exception_class' => $e::class,
                    'message' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
                ], $e);
            } catch (Throwable) {
                // Logging must never throw.
            }

            return null;
        }
    }
}
