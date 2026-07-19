<?php

declare(strict_types=1);

namespace App\Core\Security\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Writes a CSP violation event to LogBull outside the browser report request cycle.
 */
final class LogCspViolationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 15;

    public function __construct(
        public readonly ?string $documentUri,
        public readonly ?string $violatedDirective,
        public readonly ?string $blockedUri,
    ) {
    }

    public function handle(): void
    {
        try {
            Log::channel('logbull')->warning('csp.violation', [
                'document_uri' => $this->documentUri,
                'violated_directive' => $this->violatedDirective,
                'blocked_uri' => $this->blockedUri,
            ]);
        } catch (\Throwable) {
            // Fire-and-forget telemetry — never rethrow.
        }
    }
}
