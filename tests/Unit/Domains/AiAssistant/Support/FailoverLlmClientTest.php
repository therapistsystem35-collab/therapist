<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\GeminiToolTurnResult;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Support\FailoverLlmClient;

it('fails over to the next provider on retryable HTTP errors', function (): void {
    $primary = Mockery::mock(IGeminiInteractionsClient::class);
    $primary->shouldReceive('routeCapability')
        ->once()
        ->andThrow(new GeminiInteractionException('OpenRouter returned HTTP 429.', 429));

    $secondary = Mockery::mock(IGeminiInteractionsClient::class);
    $secondary->shouldReceive('routeCapability')
        ->once()
        ->andReturn(new CapabilityRouteResult(CopilotCapability::Database, 0.9));

    $client = new FailoverLlmClient([
        'openrouter' => $primary,
        'gemini' => $secondary,
    ]);

    $result = $client->routeCapability(new CopilotMessageData(
        therapistId: 1,
        message: 'How many patients?',
        pageClass: '',
        patientMode: false,
    ));

    expect($result->capability)->toBe(CopilotCapability::Database)
        ->and($result->confidence)->toBe(0.9);
});

it('keeps tool continue on the provider that started the turn', function (): void {
    $start = new GeminiToolTurnResult(
        interactionId: 'openrouter:abc',
        status: 'requires_action',
        text: null,
        functionCalls: [],
    );
    $final = new GeminiToolTurnResult(
        interactionId: 'openrouter:abc',
        status: 'completed',
        text: 'You have 3 patients.',
        functionCalls: [],
    );

    $openrouter = Mockery::mock(IGeminiInteractionsClient::class);
    $openrouter->shouldReceive('startToolTurn')->once()->andReturn($start);
    $openrouter->shouldReceive('continueWithToolResults')->once()->andReturn($final);

    $gemini = Mockery::mock(IGeminiInteractionsClient::class);
    $gemini->shouldNotReceive('continueWithToolResults');

    $client = new FailoverLlmClient([
        'openrouter' => $openrouter,
        'gemini' => $gemini,
    ]);

    $started = $client->startToolTurn('sys', 'msg', [], []);
    $continued = $client->continueWithToolResults($started->interactionId, [], [], 'sys');

    expect($continued->text)->toBe('You have 3 patients.');
});

it('does not failover on non-retryable errors', function (): void {
    $primary = Mockery::mock(IGeminiInteractionsClient::class);
    $primary->shouldReceive('routeCapability')
        ->once()
        ->andThrow(new GeminiInteractionException('OpenRouter API key is not configured.'));

    $secondary = Mockery::mock(IGeminiInteractionsClient::class);
    $secondary->shouldNotReceive('routeCapability');

    $client = new FailoverLlmClient([
        'openrouter' => $primary,
        'gemini' => $secondary,
    ]);

    expect(fn () => $client->routeCapability(new CopilotMessageData(
        therapistId: 1,
        message: 'hi',
        pageClass: '',
        patientMode: false,
    )))->toThrow(GeminiInteractionException::class);
});

it('stops after failover_max_providers even when more providers remain', function (): void {
    config(['ai-assistant.failover_max_providers' => 2]);

    $first = Mockery::mock(IGeminiInteractionsClient::class);
    $first->shouldReceive('routeCapability')
        ->once()
        ->andThrow(new GeminiInteractionException('Cloudflare returned HTTP 503.', 503));

    $second = Mockery::mock(IGeminiInteractionsClient::class);
    $second->shouldReceive('routeCapability')
        ->once()
        ->andThrow(new GeminiInteractionException('OpenRouter returned HTTP 503.', 503));

    $third = Mockery::mock(IGeminiInteractionsClient::class);
    $third->shouldNotReceive('routeCapability');

    $client = new FailoverLlmClient([
        'cloudflare' => $first,
        'openrouter' => $second,
        'gemini' => $third,
    ]);

    expect(fn () => $client->routeCapability(new CopilotMessageData(
        therapistId: 1,
        message: 'How many patients?',
        pageClass: '',
        patientMode: false,
    )))->toThrow(GeminiInteractionException::class);
});
