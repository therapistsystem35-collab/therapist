<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class OpenAiChatClient
{
    private const TIMEOUT_SECONDS = 90;

    public function __construct(
        private readonly CaseAgentBriefDebugLogger $debugLogger,
    ) {}

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  list<array<string, mixed>>|null  $tools
     * @return array<string, mixed>
     */
    public function chat(array $messages, ?array $tools = null, string $label = 'chat'): array
    {
        $apiKey = trim((string) config('services.openai.key'));

        if ($apiKey === '') {
            throw new CaseAgentBriefCannotGenerateException('The case brief service is not configured.');
        }

        $model = (string) config('services.openai.model', 'gpt-5.4-mini');
        $payload = [
            'model' => $model,
            'messages' => $messages,
        ];

        if (! str_starts_with(strtolower($model), 'gpt-5')) {
            $payload['temperature'] = 0.2;
        }

        if ($tools !== null) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        $this->debugLogger->openaiRequest($label, $model, $messages, $tools);

        $startedAt = hrtime(true);

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->post($this->completionsUrl(), $payload);
        } catch (ConnectionException $exception) {
            $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
            $this->debugLogger->openaiError($label, 0, $durationMs, $exception->getMessage());

            throw new CaseAgentBriefCannotGenerateException('The case brief service is unavailable.');
        }

        $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        if (! $response->successful()) {
            $status = $response->status();
            $message = $this->messageForStatus($status);
            $this->debugLogger->openaiError(
                $label,
                $status,
                $durationMs,
                $message.$this->apiErrorSuffix($response->json()),
            );

            if (! $this->debugLogger->enabled()) {
                Log::warning('case_agent_brief.openai_http', ['status' => $status]);
            }

            throw new CaseAgentBriefCannotGenerateException($message);
        }

        $json = $response->json();

        if (! is_array($json)) {
            $this->debugLogger->openaiError($label, $response->status(), $durationMs, 'Response was not JSON.');

            throw new CaseAgentBriefCannotGenerateException;
        }

        $this->debugLogger->openaiResponse(
            $label,
            $response->status(),
            $durationMs,
            $this->responsePreview($json),
        );

        return $json;
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function responsePreview(array $json): string
    {
        $choice = is_array($json['choices'][0] ?? null) ? $json['choices'][0] : [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $content = (string) ($message['content'] ?? '');
        $toolCalls = is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [];
        $usage = is_array($json['usage'] ?? null) ? $json['usage'] : [];

        $toolNames = [];

        foreach ($toolCalls as $call) {
            if (! is_array($call)) {
                continue;
            }

            $function = is_array($call['function'] ?? null) ? $call['function'] : [];
            $name = trim((string) ($function['name'] ?? ''));

            if ($name !== '') {
                $toolNames[] = $name;
            }
        }

        $lines = [
            'finish_reason : '.(string) ($choice['finish_reason'] ?? '-'),
            'content_chars : '.strlen($content),
            'tool_calls    : '.count($toolCalls),
        ];

        if ($usage !== []) {
            $lines[] = sprintf(
                'usage         : prompt=%s completion=%s total=%s',
                (string) ($usage['prompt_tokens'] ?? '-'),
                (string) ($usage['completion_tokens'] ?? '-'),
                (string) ($usage['total_tokens'] ?? '-'),
            );
        }

        if ($toolNames !== []) {
            $lines[] = 'tools         : '.implode(', ', $toolNames);
        }

        if (trim($content) !== '') {
            $lines[] = '';
            $lines[] = $content;
        }

        return implode("\n", $lines);
    }

    private function apiErrorSuffix(mixed $json): string
    {
        if (! is_array($json)) {
            return '';
        }

        $error = $json['error'] ?? null;
        $apiMessage = is_array($error)
            ? trim((string) ($error['message'] ?? ''))
            : trim((string) $error);

        if ($apiMessage === '') {
            return '';
        }

        return ' | api: '.$apiMessage;
    }

    private function completionsUrl(): string
    {
        return rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/').'/chat/completions';
    }

    private function messageForStatus(int $status): string
    {
        return match ($status) {
            401, 403 => 'The case brief service is not configured.',
            404 => 'The selected model is not available.',
            429 => 'The case brief service is rate limited. Try again shortly.',
            default => $status >= 400 && $status < 500
                ? 'The case brief service rejected the request.'
                : 'The case brief service is unavailable.',
        };
    }
}
