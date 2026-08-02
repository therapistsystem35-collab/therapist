<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Support\OpenRouterChatClient;
use App\Domains\AiAssistant\Support\OpenRouterConversationStore;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'ai-assistant.provider' => 'openrouter',
        'ai-assistant.openrouter.api_key' => 'test-or-key',
        'ai-assistant.openrouter.base_url' => 'https://openrouter.ai/api/v1',
        'ai-assistant.openrouter.model' => 'openai/gpt-4o',
        'ai-assistant.openrouter.timeout' => 10,
    ]);
});

it('routes capability via OpenRouter chat completions', function (): void {
    Http::fake([
        'openrouter.ai/api/v1/chat/completions' => Http::response([
            'id' => 'gen-1',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"capability":"database","confidence":0.94,"reject_code":null}',
                    ],
                ],
            ],
            'usage' => [
                'prompt_tokens' => 11,
                'completion_tokens' => 9,
                'total_tokens' => 20,
            ],
        ], 200),
    ]);

    $accumulator = app(\App\Domains\AiAssistant\Support\LlmUsageAccumulator::class);
    $accumulator->reset();

    $client = new OpenRouterChatClient(new OpenRouterConversationStore);
    $result = $client->routeCapability(new CopilotMessageData(
        therapistId: 1,
        message: 'How many patients do I have?',
        pageClass: 'Dashboard',
        patientMode: false,
    ));

    expect($result->capability)->toBe(CopilotCapability::Database)
        ->and($result->confidence)->toBe(0.94)
        ->and($result->rejectCode)->toBeNull()
        ->and($accumulator->totals()->promptTokens)->toBe(11)
        ->and($accumulator->totals()->completionTokens)->toBe(9)
        ->and($accumulator->totals()->totalTokens)->toBe(20);

    Http::assertSent(function ($request): bool {
        return str_contains($request->url(), '/chat/completions')
            && $request->hasHeader('Authorization', 'Bearer test-or-key')
            && ($request['model'] ?? null) === 'openai/gpt-4o';
    });
});

it('starts a tool turn and continues with tool results', function (): void {
    Http::fake([
        'openrouter.ai/api/v1/chat/completions' => Http::sequence()
            ->push([
                'id' => 'gen-tools',
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [
                                [
                                    'id' => 'call_abc',
                                    'type' => 'function',
                                    'function' => [
                                        'name' => 'patientCount',
                                        'arguments' => '{"status":"all"}',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200)
            ->push([
                'id' => 'gen-final',
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'You have 12 patients.',
                        ],
                    ],
                ],
            ], 200),
    ]);

    $client = new OpenRouterChatClient(new OpenRouterConversationStore);

    $start = $client->startToolTurn(
        systemInstruction: 'Use tools.',
        userInput: 'How many patients?',
        tools: [
            [
                'type' => 'function',
                'name' => 'patientCount',
                'description' => 'Count patients',
                'parameters' => ['type' => 'object', 'properties' => new stdClass],
            ],
        ],
    );

    expect($start->hasFunctionCalls())->toBeTrue()
        ->and($start->functionCalls[0]->name)->toBe('patientCount')
        ->and($start->interactionId)->not->toBeEmpty();

    $continued = $client->continueWithToolResults(
        previousInteractionId: $start->interactionId,
        functionResults: [
            [
                'call' => $start->functionCalls[0],
                'result' => ['count' => 12, 'status' => 'all'],
            ],
        ],
        tools: [
            [
                'type' => 'function',
                'name' => 'patientCount',
                'description' => 'Count patients',
                'parameters' => ['type' => 'object', 'properties' => new stdClass],
            ],
        ],
        systemInstruction: 'Use tools.',
    );

    expect($continued->text)->toBe('You have 12 patients.')
        ->and($continued->hasFunctionCalls())->toBeFalse();
});

it('falls back by throwing when route JSON is malformed', function (): void {
    Http::fake([
        'openrouter.ai/api/v1/chat/completions' => Http::response([
            'choices' => [
                ['message' => ['role' => 'assistant', 'content' => 'not-json']],
            ],
        ], 200),
    ]);

    $client = new OpenRouterChatClient(new OpenRouterConversationStore);

    expect(fn () => $client->routeCapability(new CopilotMessageData(
        therapistId: 1,
        message: 'hello',
        pageClass: '',
        patientMode: false,
    )))->toThrow(GeminiInteractionException::class, 'not valid JSON');
});
