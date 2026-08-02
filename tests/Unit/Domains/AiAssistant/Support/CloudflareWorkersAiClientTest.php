<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Support\CloudflareWorkersAiClient;
use App\Domains\AiAssistant\Support\OpenRouterConversationStore;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'ai-assistant.cloudflare.api_key' => 'cfut_test',
        'ai-assistant.cloudflare.account_id' => 'acct_test',
        'ai-assistant.cloudflare.model' => '@cf/google/gemma-4-26b-a4b-it',
        'ai-assistant.cloudflare.models' => [
            '@cf/zai-org/glm-4.7-flash',
        ],
        'ai-assistant.cloudflare.timeout' => 10,
        'ai-assistant.cloudflare.max_completion_tokens' => 256,
    ]);
});

it('routes via Cloudflare Workers AI chat completions', function (): void {
    Http::fake([
        'api.cloudflare.com/client/v4/accounts/acct_test/ai/v1/chat/completions' => Http::response([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"capability":"database","confidence":0.91,"reject_code":null}',
                    ],
                ],
            ],
        ], 200),
    ]);

    $client = new CloudflareWorkersAiClient(new OpenRouterConversationStore);
    $result = $client->routeCapability(new CopilotMessageData(
        therapistId: 1,
        message: 'How many patients?',
        pageClass: '',
        patientMode: false,
    ));

    expect($result->capability)->toBe(CopilotCapability::Database)
        ->and($result->confidence)->toBe(0.91);

    Http::assertSent(function ($request): bool {
        $body = $request->data();

        return str_contains($request->url(), '/ai/v1/chat/completions')
            && $request->hasHeader('Authorization', 'Bearer cfut_test')
            && ($body['model'] ?? null) === '@cf/google/gemma-4-26b-a4b-it';
    });
});

it('fails over to the next Cloudflare model on retryable errors', function (): void {
    Http::fake([
        'api.cloudflare.com/*' => Http::sequence()
            ->push(['errors' => [['message' => 'quota']]], 429)
            ->push([
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => '{"capability":"reject","confidence":0.99,"reject_code":"other_offtopic"}',
                        ],
                    ],
                ],
            ], 200),
    ]);

    $client = new CloudflareWorkersAiClient(new OpenRouterConversationStore);
    $result = $client->routeCapability(new CopilotMessageData(
        therapistId: 1,
        message: 'Tell me a joke',
        pageClass: '',
        patientMode: false,
    ));

    expect($result->capability)->toBe(CopilotCapability::Reject);

    Http::assertSentCount(2);
});
