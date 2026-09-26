<?php

declare(strict_types=1);

use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Services\OpenAiChatClient;
use Illuminate\Support\Facades\Http;

it('maps OpenAI status codes to safe sheet messages', function (int $status, string $message): void {
    config()->set('services.openai.key', 'test-openai-key');
    config()->set('services.openai.base_url', 'https://api.openai.com/v1');
    config()->set('services.openai.model', 'gpt-5.4-mini');

    Http::fake([
        'https://api.openai.com/v1/chat/completions' => Http::response(['error' => 'hidden'], $status),
    ]);

    expect(fn () => app(OpenAiChatClient::class)->chat([
        ['role' => 'user', 'content' => 'ping'],
    ]))->toThrow(CaseAgentBriefCannotGenerateException::class, $message);
})->with([
    [401, 'The case brief service is not configured.'],
    [404, 'The selected model is not available.'],
    [429, 'The case brief service is rate limited. Try again shortly.'],
    [400, 'The case brief service rejected the request.'],
    [503, 'The case brief service is unavailable.'],
]);
