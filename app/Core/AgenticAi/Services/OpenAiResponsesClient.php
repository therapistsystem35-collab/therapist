<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\DTO\CaseAgentBriefRequestTrace;
use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRequestRepository;
use App\Core\Support\CircuitBreaker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class OpenAiResponsesClient
{
    /** Total request budget (read). Connect is shorter so hung TLS fails fast. */
    private const TIMEOUT_SECONDS = 45;

    private const CONNECT_TIMEOUT_SECONDS = 5;

    private readonly CircuitBreaker $circuitBreaker;

    public function __construct(
        private readonly CaseAgentBriefDebugLogger $debugLogger,
        private readonly CaseAgentBriefRequestRepository $requestRepository,
    ) {
        $this->circuitBreaker = new CircuitBreaker(
            name: 'openai',
            failureThreshold: 5,
            openSeconds: 60,
            maxInflight: 3,
            refusal: static fn (bool $open): CaseAgentBriefCannotGenerateException => new CaseAgentBriefCannotGenerateException($open
                ? 'The case brief service is temporarily unavailable. Try again shortly.'
                : 'The case brief service is busy. Try again shortly.'),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $input
     * @param  list<array<string, mixed>>|null  $tools
     * @return array<string, mixed>
     */
    public function respond(
        array $input,
        ?array $tools = null,
        string $label = 'respond',
        ?CaseAgentBriefRequestTrace $trace = null,
        ?string $previousResponseId = null,
        ?string $instructions = null,
    ): array {
        $apiKey = trim((string) config('services.openai.key'));

        if ($apiKey === '') {
            throw new CaseAgentBriefCannotGenerateException('The case brief service is not configured.');
        }

        $model = (string) config('services.openai.model', 'gpt-5.4-mini');
        $payload = [
            'model' => $model,
            'input' => $input,
            'store' => true,
        ];

        if ($previousResponseId !== null && $previousResponseId !== '') {
            $payload['previous_response_id'] = $previousResponseId;
        }

        if ($instructions !== null && $instructions !== '') {
            $payload['instructions'] = $instructions;
        }

        if (! str_starts_with(strtolower($model), 'gpt-5')) {
            $payload['temperature'] = 0.2;
        }

        if ($tools !== null) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        if ($trace !== null) {
            $payload['metadata'] = [
                'brief_id' => (string) $trace->briefId,
                'label' => $trace->label,
                'therapist_id' => (string) $trace->therapistId,
            ];
        }

        $this->debugLogger->openaiRequest($label, $model, $input, $tools);

        return $this->circuitBreaker->run(function () use ($apiKey, $payload, $label, $model, $input, $trace): array {
            $startedAt = hrtime(true);

            try {
                $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                    ->timeout(self::TIMEOUT_SECONDS)
                    ->withToken($apiKey)
                    ->acceptJson()
                    ->asJson()
                    ->post($this->responsesUrl(), $payload);
            } catch (ConnectionException $exception) {
                $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
                $this->debugLogger->openaiError($label, 0, $durationMs, $exception->getMessage());
                $this->persistTrace($trace, $model, $durationMs, $input, null, CaseAgentBriefRequestStatus::Failed);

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
                    $input,
                    is_array($response->json()) ? $response->json() : ['error' => $message],
                    CaseAgentBriefRequestStatus::Failed,
                );

                throw new CaseAgentBriefCannotGenerateException($message);
            }

            $json = $response->json();

            if (! is_array($json)) {
                $this->debugLogger->openaiError($label, $response->status(), $durationMs, 'Response was not JSON.');
                $this->persistTrace($trace, $model, $durationMs, $input, null, CaseAgentBriefRequestStatus::Failed);

                throw new CaseAgentBriefCannotGenerateException;
            }

            $this->debugLogger->openaiResponse(
                $label,
                $response->status(),
                $durationMs,
                $this->responsePreview($json),
            );
            $this->persistTrace($trace, $model, $durationMs, $input, $json, CaseAgentBriefRequestStatus::Success);

            return $json;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $input
     * @param  array<string, mixed>|null  $response
     */
    private function persistTrace(
        ?CaseAgentBriefRequestTrace $trace,
        string $model,
        int $durationMs,
        array $input,
        ?array $response,
        CaseAgentBriefRequestStatus $status,
    ): void {
        if ($trace === null) {
            return;
        }

        $this->requestRepository->record($trace, $model, $status, $durationMs, $input, $response);
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function responsePreview(array $json): string
    {
        $output = is_array($json['output'] ?? null) ? $json['output'] : [];
        $content = '';
        $toolNames = [];

        foreach ($output as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = (string) ($item['type'] ?? '');

            if ($type === 'function_call') {
                $name = trim((string) ($item['name'] ?? ''));

                if ($name !== '') {
                    $toolNames[] = $name;
                }

                continue;
            }

            if ($type !== 'message') {
                continue;
            }

            foreach (is_array($item['content'] ?? null) ? $item['content'] : [] as $part) {
                if (is_array($part) && ($part['type'] ?? '') === 'output_text') {
                    $content .= (string) ($part['text'] ?? '');
                }
            }
        }

        $usage = is_array($json['usage'] ?? null) ? $json['usage'] : [];
        $lines = [
            'status        : '.(string) ($json['status'] ?? '-'),
            'content_chars : '.strlen($content),
            'tool_calls    : '.count($toolNames),
        ];

        if ($usage !== []) {
            $lines[] = sprintf(
                'usage         : prompt=%s completion=%s total=%s',
                (string) ($usage['input_tokens'] ?? $usage['prompt_tokens'] ?? '-'),
                (string) ($usage['output_tokens'] ?? $usage['completion_tokens'] ?? '-'),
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
