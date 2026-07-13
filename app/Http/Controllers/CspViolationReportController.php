<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * Accepts browser CSP violation reports (report-uri / Reporting API).
 *
 * Logs a compact structured event to LogBull — no full request body, no PII.
 */
final class CspViolationReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        try {
            $payload = $request->json()->all();

            if ($payload === []) {
                $payload = $request->all();
            }

            $report = is_array($payload['csp-report'] ?? null)
                ? $payload['csp-report']
                : (is_array($payload['body'] ?? null) ? $payload['body'] : $payload);

            Log::channel('logbull')->warning('csp.violation', [
                'document_uri' => $this->stringOrNull($report['document-uri'] ?? $report['documentURL'] ?? null),
                'violated_directive' => $this->stringOrNull($report['violated-directive'] ?? $report['effectiveDirective'] ?? null),
                'blocked_uri' => $this->stringOrNull($report['blocked-uri'] ?? $report['blockedURL'] ?? null),
            ]);
        } catch (\Throwable) {
            // Never fail the browser report POST — swallow logging errors silently.
        }

        return response('', Response::HTTP_NO_CONTENT);
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return mb_substr($value, 0, 2048);
    }
}
