<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fires a ShouldBroadcastNow event without letting a Reverb outage fail the caller. The live signal is a
 * nicety on top of data that is already saved (the inbox and calendar refetch on their own), so a refused or
 * hung Reverb must never turn a committed write into a 500 the user retries. One warning a minute while it
 * is down, so an outage does not flood the log.
 */
final class RealtimeBroadcast
{
    private const int WARN_EVERY_SECONDS = 60;

    public static function fire(object $event): void
    {
        try {
            event($event);
        } catch (Throwable $exception) {
            self::warn($event, $exception);
        }
    }

    private static function warn(object $event, Throwable $exception): void
    {
        try {
            if (! Cache::add('realtime:broadcast_failed:warned', 1, self::WARN_EVERY_SECONDS)) {
                return;
            }

            Log::warning('Realtime broadcast failed; the change is saved, only the live update was skipped.', [
                'event' => $event::class,
                'exception_class' => $exception::class,
                'error' => $exception->getMessage(),
            ]);
        } catch (Throwable) {
            // A failed warning must not escape either.
        }
    }
}
