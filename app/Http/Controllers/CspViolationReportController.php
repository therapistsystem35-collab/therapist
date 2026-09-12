<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Security\Jobs\LogCspViolationJob;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Accepts browser CSP violation reports (report-uri / Reporting API).
 *
 * Dispatches a compact structured event to system_errors via queue — no full request body, no PII.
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

            LogCspViolationJob::dispatch(
                $this->stringOrNull($report['document-uri'] ?? $report['documentURL'] ?? null),
                $this->stringOrNull($report['violated-directive'] ?? $report['effectiveDirective'] ?? null),
                $this->stringOrNull($report['blocked-uri'] ?? $report['blockedURL'] ?? null),
            );
        } catch (\Throwable) {
            // Never fail the browser report POST — swallow dispatch errors silently.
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
