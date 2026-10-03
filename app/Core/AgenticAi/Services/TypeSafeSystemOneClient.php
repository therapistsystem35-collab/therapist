<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\DTO\CaseAgentBriefRequestTrace;
use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRequestRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class TypeSafeSystemOneClient
{
    private const TIMEOUT_SECONDS = 60;

    public function __construct(
        private readonly CaseAgentBriefDebugLogger $debugLogger,
        private readonly CaseAgentBriefRequestRepository $requestRepository,
    ) {}

    /**
     * @param  array<string, mixed>|string  $state
     * @param  array<string, array<string, mixed>>  $questions
     * @return array<string, mixed>
     */
    public function decide(
        array|string $state,
        array $questions,
        string $label = 'typesafe',
        ?CaseAgentBriefRequestTrace $trace = null,
    ): array {
        $apiKey = trim((string) config('services.typesafe.key'));

        if ($apiKey === '') {
            throw new CaseAgentBriefCannotGenerateException('The case brief service is not configured.');
        }

        $model = (string) config('services.typesafe.model', 'jev-latest');
        $payload = [
            'model' => $model,
            'state' => $state,
            'questions' => $questions,
        ];
        $requestMessages = [
            [
                'role' => 'system',
                'content' => 'typesafe.systemone.'.$label,
            ],
            [
                'role' => 'user',
                'content' => is_string($state) ? $state : (string) json_encode($state, JSON_UNESCAPED_UNICODE),
            ],
        ];

        $this->debugLogger->event('typesafe.request.'.$label, [
            'model' => $model,
            'question_count' => count($questions),
        ], is_string($state) ? $state : (string) json_encode($state, JSON_UNESCAPED_UNICODE));

        $startedAt = hrtime(true);

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->post($this->endpointUrl(), $payload);
        } catch (ConnectionException $exception) {
            $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
            $this->debugLogger->event('typesafe.error.'.$label, [
                'status' => 0,
                'duration_ms' => $durationMs,
                'message' => $exception->getMessage(),
            ]);
            $this->persistTrace($trace, $model, $durationMs, $requestMessages, null, CaseAgentBriefRequestStatus::Failed);

            throw new CaseAgentBriefCannotGenerateException('The case brief service is unavailable.');
        }

        $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        if (! $response->successful()) {
            $status = $response->status();
            $message = $this->messageForStatus($status);
            $this->debugLogger->event('typesafe.error.'.$label, [
                'status' => $status,
                'duration_ms' => $durationMs,
                'message' => $message,
            ]);

            if (! $this->debugLogger->enabled()) {
                Log::warning('case_agent_brief.typesafe_http', ['status' => $status]);
            }

            $this->persistTrace(
                $trace,
                $model,
                $durationMs,
                $requestMessages,
                is_array($response->json()) ? $response->json() : ['error' => $message],
                CaseAgentBriefRequestStatus::Failed,
            );

            throw new CaseAgentBriefCannotGenerateException($message);
        }

        $json = $response->json();

        if (! is_array($json) || ! is_array($json['answers'] ?? null)) {
            $this->debugLogger->event('typesafe.error.'.$label, [
                'status' => $response->status(),
                'duration_ms' => $durationMs,
                'message' => 'Response was not a TypeSafe answers payload.',
            ]);
            $this->persistTrace($trace, $model, $durationMs, $requestMessages, null, CaseAgentBriefRequestStatus::Failed);

            throw new CaseAgentBriefCannotGenerateException;
        }

        $this->debugLogger->event('typesafe.response.'.$label, [
            'status' => $response->status(),
            'duration_ms' => $durationMs,
            'answer_count' => count($json['answers']),
        ], (string) json_encode($json['answers'], JSON_UNESCAPED_UNICODE));
        $this->persistTrace($trace, $model, $durationMs, $requestMessages, $json, CaseAgentBriefRequestStatus::Success);

        return $json;
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>|null  $response
     */
    private function persistTrace(
        ?CaseAgentBriefRequestTrace $trace,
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

    private function endpointUrl(): string
    {
        return rtrim((string) config('services.typesafe.base_url', 'https://api.typesafe.ai/v1'), '/').'/systemone';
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
