<?php

declare(strict_types=1);

use App\Domains\Automation\Clients\MetaGraphDiagnosticClient;
use App\Domains\Automation\Clients\MetaGraphWhatsAppClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'services.meta_whatsapp.access_token' => 'test-token',
        'services.meta_whatsapp.phone_number_id' => '123',
        'services.meta_whatsapp.timeout' => 15,
        'services.meta_whatsapp.connect_timeout' => 5,
    ]);
});

it('opens the connection within the connect timeout and keeps the total timeout for a send', function (): void {
    $seen = [];
    Http::fake(function (Request $request, array $options) use (&$seen) {
        $seen = [$options['connect_timeout'], $options['timeout']];

        return Http::response(['messages' => [['id' => 'wamid.1']]]);
    });

    expect(app(MetaGraphWhatsAppClient::class)->sendText('9611000000', 'hi'))->toBe('wamid.1')
        ->and($seen)->toBe([5, 15]);
});

it('uses the same connect timeout for the diagnostic reads', function (): void {
    $seen = [];
    Http::fake(function (Request $request, array $options) use (&$seen) {
        $seen = [$options['connect_timeout'], $options['timeout']];

        return Http::response(['id' => '123']);
    });

    expect(app(MetaGraphDiagnosticClient::class)->get('123')['ok'])->toBeTrue()
        ->and($seen)->toBe([5, 15]);
});
