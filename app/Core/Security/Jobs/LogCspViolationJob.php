<?php

declare(strict_types=1);

namespace App\Core\Security\Jobs;

use App\Core\ExceptionHandling\SystemErrorReporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Persists a CSP violation event to system_errors outside the browser report request cycle.
 */
final class LogCspViolationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly ?string $documentUri,
        public readonly ?string $violatedDirective,
        public readonly ?string $blockedUri,
    ) {}

    public function handle(): void
    {
        try {
            SystemErrorReporter::report('csp.violation', 'warning', [
                'document_uri' => $this->documentUri,
                'violated_directive' => $this->violatedDirective,
                'blocked_uri' => $this->blockedUri,
            ]);
        } catch (\Throwable) {
            // Fire-and-forget telemetry — never rethrow.
        }
    }
}
