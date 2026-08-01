<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

final class GeminiInteractionsClient implements IGeminiInteractionsClient
{
    private const ROUTER_SYSTEM_INSTRUCTION = <<<'PROMPT'
You are the capability router for TheraLink Therapist Copilot — a domain-specific assistant for a physiotherapy management system.

Choose exactly one capability for the therapist's message:

- database: questions about the therapist's own patients, appointments, sessions, exercises, reports, or practice statistics stored in the system
- ui_help: how to navigate or use the TheraLink application (where to click, how to create a case, find the calendar, etc.)
- medical: limited clinical knowledge questions about conditions, rehab themes, exercises, or protocols (generic knowledge — not inventing patient-specific advice from memory)
- reject: anything outside scope (general knowledge, weather, politics, programming, finance, entertainment, legal advice, creating/updating/deleting records, or unrelated chat)

Return JSON only with keys "capability" and "confidence" (0 to 1). Prefer reject when unsure.
PROMPT;

    public function routeCapability(CopilotMessageData $data): CapabilityRouteResult
    {
        $apiKey = (string) config('ai-assistant.gemini.api_key', '');
        $baseUrl = rtrim((string) config('ai-assistant.gemini.base_url'), '/');
        $model = (string) config('ai-assistant.gemini.model');
        $timeout = (int) config('ai-assistant.gemini.timeout', 30);
        $apiRevision = (string) config('ai-assistant.gemini.api_revision', '2026-05-20');

        if ($apiKey === '') {
            throw new GeminiInteractionException('Gemini API key is not configured.');
        }

        $modeLabel = $data->patientMode ? 'patient' : 'general';
        $input = sprintf(
            "Therapist context: mode=%s; current_page=%s\n\nMessage:\n%s",
            $modeLabel,
            $data->pageClass !== '' ? $data->pageClass : '(unknown)',
            $data->message,
        );

        $payload = [
            'model' => $model,
            'input' => $input,
            'system_instruction' => self::ROUTER_SYSTEM_INSTRUCTION,
            'response_format' => [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'capability' => [
                            'type' => 'string',
                            'enum' => ['database', 'ui_help', 'medical', 'reject'],
                            'description' => 'Selected copilot capability.',
                        ],
                        'confidence' => [
                            'type' => 'number',
                            'minimum' => 0,
                            'maximum' => 1,
                            'description' => 'Confidence score between 0 and 1.',
                        ],
                    ],
                    'required' => ['capability', 'confidence'],
                ],
            ],
        ];

        try {
            $response = Http::withHeaders([
                'x-goog-api-key' => $apiKey,
                'Content-Type' => 'application/json',
                'Api-Revision' => $apiRevision,
            ])
                ->timeout($timeout)
                ->acceptJson()
                ->post($baseUrl.'/interactions', $payload);
        } catch (ConnectionException $e) {
            throw new GeminiInteractionException('Gemini Interactions request failed to connect.', 0, $e);
        } catch (Throwable $e) {
            throw new GeminiInteractionException('Gemini Interactions request failed.', 0, $e);
        }

        if (! $response->successful()) {
            throw new GeminiInteractionException(
                sprintf('Gemini Interactions returned HTTP %d.', $response->status()),
            );
        }

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];

        try {
            return $this->parseRouteResult($body);
        } catch (GeminiInteractionException) {
            return new CapabilityRouteResult(CopilotCapability::Reject, 0.0);
        }
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function parseRouteResult(array $body): CapabilityRouteResult
    {
        $text = $this->extractOutputText($body);

        if ($text === null || $text === '') {
            throw new GeminiInteractionException('Gemini Interactions response contained no output text.');
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            throw new GeminiInteractionException('Gemini Interactions output was not valid JSON.');
        }

        $capabilityRaw = $decoded['capability'] ?? null;
        $confidenceRaw = $decoded['confidence'] ?? null;

        if (! is_string($capabilityRaw) || ! is_numeric($confidenceRaw)) {
            throw new GeminiInteractionException('Gemini Interactions JSON missing capability or confidence.');
        }

        $capability = CopilotCapability::tryFromRouterValue($capabilityRaw);

        if ($capability === null) {
            throw new GeminiInteractionException('Gemini Interactions returned an unknown capability.');
        }

        $confidence = (float) $confidenceRaw;

        if ($confidence < 0.0 || $confidence > 1.0) {
            throw new GeminiInteractionException('Gemini Interactions confidence out of range.');
        }

        return new CapabilityRouteResult($capability, $confidence);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function extractOutputText(array $body): ?string
    {
        if (isset($body['output_text']) && is_string($body['output_text']) && $body['output_text'] !== '') {
            return trim($body['output_text']);
        }

        $steps = $body['steps'] ?? null;

        if (! is_array($steps)) {
            return null;
        }

        for ($i = count($steps) - 1; $i >= 0; $i--) {
            $step = $steps[$i];

            if (! is_array($step) || ($step['type'] ?? null) !== 'model_output') {
                continue;
            }

            $content = $step['content'] ?? null;

            if (! is_array($content)) {
                continue;
            }

            foreach ($content as $part) {
                if (! is_array($part)) {
                    continue;
                }

                if (($part['type'] ?? null) === 'text' && isset($part['text']) && is_string($part['text'])) {
                    return trim($part['text']);
                }
            }
        }

        return null;
    }
}
