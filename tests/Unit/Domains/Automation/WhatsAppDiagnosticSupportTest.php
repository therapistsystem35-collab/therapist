<?php

declare(strict_types=1);

use App\Domains\Automation\Clients\MetaGraphDiagnosticClient;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\WhatsAppTemplatePayloadBuilder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('uses the live template payload shape with digits-only to and ordered buttons', function (): void {
    $payload = app(WhatsAppTemplatePayloadBuilder::class)->build(
        '96170123456',
        new WhatsAppTemplateMessage(
            WhatsAppTemplate::AppointmentReminder,
            'en',
            ['Rana', 'Nov 11'],
            [1 => ' contact-code ', 0 => 'map-code'],
        ),
        ['Rana', 'Nov 11'],
    );

    expect($payload['to'])->toBe('96170123456')
        ->and($payload['template']['name'])->toBe('appointment_reminder')
        ->and($payload['template']['language'])->toBe(['code' => 'en'])
        ->and($payload['template']['components'][0]['parameters'])->toBe([
            ['type' => 'text', 'text' => 'Rana'],
            ['type' => 'text', 'text' => 'Nov 11'],
        ])
        ->and($payload['template']['components'][1]['index'])->toBe('0')
        ->and($payload['template']['components'][1]['parameters'][0]['text'])->toBe('map-code')
        ->and($payload['template']['components'][2]['index'])->toBe('1')
        ->and($payload['template']['components'][2]['parameters'][0]['text'])->toBe('contact-code');
});

it('makes a GET diagnostic request with bearer auth and returns exact Graph error fields without secrets', function (): void {
    config([
        'services.meta_whatsapp.access_token' => 'super-secret-token',
        'services.meta_whatsapp.app_secret' => 'super-secret-app-secret',
        'services.meta_whatsapp.api_version' => 'v26.0',
        'services.meta_whatsapp.base_url' => 'https://graph.facebook.com',
    ]);
    Http::fake([
        'graph.facebook.com/*' => Http::response(['error' => [
            'code' => 100,
            'error_subcode' => 33,
            'message' => 'Bad field; accidental echo super-secret-token super-secret-app-secret',
            'fbtrace_id' => 'trace-123',
        ]], 400),
    ]);

    $result = app(MetaGraphDiagnosticClient::class)->get('123', ['fields' => 'health_status']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->hasHeader('Authorization', 'Bearer super-secret-token')
        && $request['fields'] === 'health_status');
    expect($result['ok'])->toBeFalse()
        ->and($result['http_status'])->toBe(400)
        ->and($result['error'])->toBe([
            'code' => 100,
            'subcode' => 33,
            'message' => 'Bad field; accidental echo [REDACTED access_token] [REDACTED app_secret]',
            'fbtrace_id' => 'trace-123',
        ]);
});
