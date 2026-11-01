<?php

declare(strict_types=1);

namespace App\Domains\Automation\Jobs;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\Actions\CheckWhatsAppQualityAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * whatsapp:check-quality on the queue, dispatched after a phone_number_quality_update webhook so a
 * quality drop is seen without waiting for the hourly run.
 */
final class CheckWhatsAppQualityJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function handle(CheckWhatsAppQualityAction $action): void
    {
        try {
            $action->execute();
        } catch (\Throwable $e) {
            try {
                SystemErrorReporter::report('whatsapp.quality_check_failed', 'warning', [
                    'exception_class' => $e::class,
                    'message' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
                ], $e);
            } catch (\Throwable) {
                // Logging must never throw.
            }
        }
    }
}
