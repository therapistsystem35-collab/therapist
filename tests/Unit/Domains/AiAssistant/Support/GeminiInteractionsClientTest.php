<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\RejectCode;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Support\GeminiInteractionsClient;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'ai-assistant.provider' => 'gemini',
        'ai-assistant.gemini.api_key' => 'test-key',
        'ai-assistant.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        'ai-assistant.gemini.model' => 'gemini-3.6-flash',
        'ai-assistant.gemini.timeout' => 10,
        'ai-assistant.gemini.api_revision' => '2026-05-20',
    ]);
});

function aiAssistantGeminiRouteBody(string $capability, float $confidence, ?string $rejectCode = null): array
{
    $payload = [
        'capability' => $capability,
        'confidence' => $confidence,
        'reject_code' => $rejectCode,
    ];

    return [
        'id' => 'v1_test',
        'status' => 'completed',
        'object' => 'interaction',
        'model' => 'gemini-3.6-flash',
        'steps' => [
            [
                'type' => 'model_output',
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode($payload, JSON_THROW_ON_ERROR),
                    ],
                ],
            ],
        ],
    ];
}

function aiAssistantSampleMessage(): CopilotMessageData
{
    return new CopilotMessageData(
        therapistId: 42,
        message: 'How many active patients do I have?',
        pageClass: 'App\\Filament\\Physio\\Pages\\Dashboard',
        patientMode: false,
    );
}

it('parses capability route results from interaction steps', function (): void {
    $client = new GeminiInteractionsClient;
    $result = $client->parseRouteResult(aiAssistantGeminiRouteBody('database', 0.98));

    expect($result->capability)->toBe(CopilotCapability::Database)
        ->and($result->confidence)->toBe(0.98)
        ->and($result->rejectCode)->toBeNull();
});

it('parses reject_code from interaction steps', function (): void {
    $client = new GeminiInteractionsClient;
    $result = $client->parseRouteResult(aiAssistantGeminiRouteBody('reject', 0.97, 'mutation'));

    expect($result->capability)->toBe(CopilotCapability::Reject)
        ->and($result->rejectCode)->toBe(RejectCode::Mutation);
});

it('parses output_text when present', function (): void {
    $client = new GeminiInteractionsClient;
    $result = $client->parseRouteResult([
        'output_text' => '{"capability":"ui_help","confidence":0.88}',
        'steps' => [],
    ]);

    expect($result->capability)->toBe(CopilotCapability::UiHelp)
        ->and($result->confidence)->toBe(0.88);
});

it('routes via HTTP Interactions API', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::response(
            aiAssistantGeminiRouteBody('medical', 0.91),
            200,
        ),
    ]);

    $client = new GeminiInteractionsClient;
    $result = $client->routeCapability(aiAssistantSampleMessage());

    expect($result->capability)->toBe(CopilotCapability::Medical)
        ->and($result->confidence)->toBe(0.91);

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/interactions'
            && $request->hasHeader('x-goog-api-key', 'test-key')
            && $request->hasHeader('Api-Revision', '2026-05-20')
            && ($request['model'] ?? null) === 'gemini-3.6-flash';
    });
});

it('falls back to reject when response JSON is malformed', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
            'status' => 'completed',
            'steps' => [
                [
                    'type' => 'model_output',
                    'content' => [
                        ['type' => 'text', 'text' => 'not-json'],
                    ],
                ],
            ],
        ], 200),
    ]);

    $client = new GeminiInteractionsClient;
    $result = $client->routeCapability(aiAssistantSampleMessage());

    expect($result->capability)->toBe(CopilotCapability::Reject)
        ->and($result->confidence)->toBe(0.0)
        ->and($result->rejectCode)->toBe(RejectCode::OtherOfftopic);
});

it('throws on HTTP 500', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['error' => 'boom'], 500),
    ]);

    $client = new GeminiInteractionsClient;

    expect(fn () => $client->routeCapability(aiAssistantSampleMessage()))
        ->toThrow(GeminiInteractionException::class);
});

it('throws when API key is missing', function (): void {
    config(['ai-assistant.gemini.api_key' => '']);

    $client = new GeminiInteractionsClient;

    expect(fn () => $client->routeCapability(aiAssistantSampleMessage()))
        ->toThrow(GeminiInteractionException::class);
});
