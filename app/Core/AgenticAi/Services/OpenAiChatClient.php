<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\DTO\OpenAiChatTrace;
use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRequestRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class OpenAiChatClient
{
    private const TIMEOUT_SECONDS = 90;

    public function __construct(
        private readonly CaseAgentBriefDebugLogger $debugLogger,
        private readonly CaseAgentBriefRequestRepository $requestRepository,
    ) {}

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  list<array<string, mixed>>|null  $tools
     * @return array<string, mixed>
     */
    public function chat(array $messages, ?array $tools = null, string $label = 'chat', ?OpenAiChatTrace $trace = null): array
    {
        $apiKey = trim((string) config('services.openai.key'));

        if ($apiKey === '') {
            throw new CaseAgentBriefCannotGenerateException('The case brief service is not configured.');
        }

        $model = (string) config('services.openai.model', 'gpt-5.4-mini');
        $payload = [
            'model' => $model,
            'input' => $messages,
            'store' => true,
        ];

        if (! str_starts_with(strtolower($model), 'gpt-5')) {
            $payload['temperature'] = 0.2;
        }

        if ($tools !== null) {
            $payload['tools'] = $this->responsesTools($tools);
            $payload['tool_choice'] = 'auto';
        }

        if ($trace !== null) {
            $payload['metadata'] = [
                'brief_id' => (string) $trace->briefId,
                'label' => $trace->label,
                'therapist_id' => (string) $trace->therapistId,
            ];
        }

        $this->debugLogger->openaiRequest($label, $model, $messages, $tools);

        $startedAt = hrtime(true);

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->post($this->responsesUrl(), $payload);
        } catch (ConnectionException $exception) {
            $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
            $this->debugLogger->openaiError($label, 0, $durationMs, $exception->getMessage());
            $this->persistTrace($trace, $model, $durationMs, $messages, null, CaseAgentBriefRequestStatus::Failed);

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

            $this->persistTrace(
                $trace,
                $model,
                $durationMs,
                $messages,
                is_array($response->json()) ? $response->json() : ['error' => $message],
                CaseAgentBriefRequestStatus::Failed,
            );

            throw new CaseAgentBriefCannotGenerateException($message);
        }

        $json = $response->json();

        if (! is_array($json)) {
            $this->debugLogger->openaiError($label, $response->status(), $durationMs, 'Response was not JSON.');
            $this->persistTrace($trace, $model, $durationMs, $messages, null, CaseAgentBriefRequestStatus::Failed);

            throw new CaseAgentBriefCannotGenerateException;
        }

        $normalized = $this->normalizeResponse($json);

        $this->debugLogger->openaiResponse(
            $label,
            $response->status(),
            $durationMs,
            $this->responsePreview($normalized),
        );
        $this->persistTrace($trace, $model, $durationMs, $messages, $normalized, CaseAgentBriefRequestStatus::Success);

        return $normalized;
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>|null  $response
     */
    private function persistTrace(
        ?OpenAiChatTrace $trace,
        string $model,
        int $durationMs,
        array $messages,
        ?array $response,
        CaseAgentBriefRequestStatus $status,
    ): void {
        if ($trace === null) {
            return;
        }

        $this->requestRepository->record($trace, $model, $status, $durationMs, $messages, $response);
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

    /**
     * @param  list<array<string, mixed>>  $tools
     * @return list<array<string, mixed>>
     */
    private function responsesTools(array $tools): array
    {
        $converted = [];

        foreach ($tools as $tool) {
            if (! is_array($tool)) {
                continue;
            }

            $function = is_array($tool['function'] ?? null) ? $tool['function'] : [];
            $name = trim((string) ($function['name'] ?? $tool['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $converted[] = [
                'type' => 'function',
                'name' => $name,
                'description' => (string) ($function['description'] ?? $tool['description'] ?? ''),
                'parameters' => is_array($function['parameters'] ?? null)
                    ? $function['parameters']
                    : (is_array($tool['parameters'] ?? null) ? $tool['parameters'] : [
                        'type' => 'object',
                        'properties' => [],
                    ]),
            ];
        }

        return $converted;
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function normalizeResponse(array $json): array
    {
        if (isset($json['choices']) && is_array($json['choices'])) {
            return $json;
        }

        $output = is_array($json['output'] ?? null) ? $json['output'] : [];
        $content = '';
        $toolCalls = [];

        foreach ($output as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = (string) ($item['type'] ?? '');

            if ($type === 'function_call') {
                $arguments = $item['arguments'] ?? '{}';

                $toolCalls[] = [
                    'id' => (string) ($item['call_id'] ?? $item['id'] ?? ''),
                    'type' => 'function',
                    'function' => [
                        'name' => (string) ($item['name'] ?? ''),
                        'arguments' => is_string($arguments) ? $arguments : json_encode($arguments),
                    ],
                ];

                continue;
            }

            if ($type !== 'message') {
                continue;
            }

            $parts = is_array($item['content'] ?? null) ? $item['content'] : [];

            foreach ($parts as $part) {
                if (! is_array($part)) {
                    continue;
                }

                if (($part['type'] ?? '') === 'output_text') {
                    $content .= (string) ($part['text'] ?? '');
                }
            }
        }

        $usage = is_array($json['usage'] ?? null) ? $json['usage'] : [];
        $prompt = (int) ($usage['input_tokens'] ?? $usage['prompt_tokens'] ?? 0);
        $completion = (int) ($usage['output_tokens'] ?? $usage['completion_tokens'] ?? 0);

        return [
            'id' => $json['id'] ?? null,
            'choices' => [[
                'finish_reason' => $toolCalls !== [] ? 'tool_calls' : 'stop',
                'message' => [
                    'content' => $content,
                    'tool_calls' => $toolCalls,
                ],
            ]],
            'usage' => [
                'prompt_tokens' => $prompt,
                'completion_tokens' => $completion,
                'total_tokens' => (int) ($usage['total_tokens'] ?? ($prompt + $completion)),
                'input_tokens' => $prompt,
                'output_tokens' => $completion,
            ],
        ];
    }

    private function responsesUrl(): string
    {
        return rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/').'/responses';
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
