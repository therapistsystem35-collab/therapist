<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rum;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * First-party Web Vitals beacon (P9-01). Always 204 — never blocks the browser.
 * Logs to the dedicated `rum` channel (not system_errors — dedupe would drop samples).
 */
final class WebVitalsBeaconController extends Controller
{
    private const array ALLOWED_NAMES = ['LCP', 'CLS', 'INP', 'TTFB'];

    private const array ALLOWED_PANELS = ['admin', 'physio', 'patient'];

    public function __invoke(Request $request): Response
    {
        try {
            if (! (bool) config('theralink.rum.enabled', true)) {
                return response('', Response::HTTP_NO_CONTENT);
            }

            $payload = $request->json()->all();

            if ($payload === []) {
                $payload = $request->all();
            }

            $name = $this->stringOrNull($payload['name'] ?? null);
            $value = $payload['value'] ?? null;

            if ($name === null || ! in_array($name, self::ALLOWED_NAMES, true) || ! is_numeric($value)) {
                return response('', Response::HTTP_NO_CONTENT);
            }

            $panel = $this->stringOrNull($payload['panel'] ?? null);
            if ($panel !== null && ! in_array($panel, self::ALLOWED_PANELS, true)) {
                $panel = null;
            }

            Log::channel('rum')->info('rum.web_vitals', [
                'panel' => $panel,
                'route' => $this->truncate($this->stringOrNull($payload['route'] ?? null), 160),
                'path' => $this->truncate($this->stringOrNull($payload['path'] ?? null), 200),
                'name' => $name,
                'value' => round((float) $value, 3),
                'rating' => $this->truncate($this->stringOrNull($payload['rating'] ?? null), 32),
                'nav_type' => $this->truncate($this->stringOrNull($payload['navType'] ?? null), 32),
                'connection' => $this->truncate($this->stringOrNull($payload['connection'] ?? null), 16),
                'metric_id' => $this->truncate($this->stringOrNull($payload['id'] ?? null), 64),
            ]);
        } catch (\Throwable) {
            // Never fail the beacon POST.
        }

        return response('', Response::HTTP_NO_CONTENT);
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function truncate(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_substr($value, 0, $max);
    }
}
