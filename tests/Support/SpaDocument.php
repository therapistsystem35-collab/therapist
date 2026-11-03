<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;

/*
|--------------------------------------------------------------------------
| Host document helpers
|--------------------------------------------------------------------------
|
| App\Core\Spa\SpaDocument prints its data as JSON in
| <script type="application/json" id="app-bootstrap">: `spa` is what
| window.__theralinkSpa holds, `document` is what boot.ts reads.
|
*/

/**
 * @return array{spa: array<string, mixed>, document: array<string, mixed>}
 */
function spaDocumentBootstrap(TestResponse|string $response): array
{
    $html = is_string($response) ? $response : (string) $response->getContent();

    expect(preg_match('#<script\b[^>]*\bid="app-bootstrap"[^>]*>(.*?)</script>#s', $html, $match))->toBe(1);

    /** @var array{spa: array<string, mixed>, document: array<string, mixed>} $data */
    $data = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);

    return $data;
}
