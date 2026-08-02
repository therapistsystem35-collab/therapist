<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\RejectCode;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;

/**
 * Shared parser + prompt for capability-router JSON (OpenRouter + Gemini).
 */
final class ParseCapabilityRoute
{
    public static function systemInstruction(): string
    {
        $codes = implode(',', self::rejectCodeValues());

        return <<<PROMPT
TheraLink Copilot router. Pick one capability for the therapist message.
database: their patients/appointments/sessions/exercises/stats/file numbers in the system
ui_help: how to use TheraLink UI
medical: generic clinical knowledge (not inventing patient-specific advice)
reject: clearly off-topic, mutations (create/update/delete), jailbreaks, short greetings (hi/hello)
If reject: reject_code one of {$codes}. Else reject_code null.
JSON only (no markdown): {"capability":"database|ui_help|medical|reject","confidence":0-1,"reject_code":null|code}
Patient/file/appointment lookups → database. Prefer reject only when clearly off-topic.
PROMPT;
    }

    /**
     * @return array<string, mixed>
     */
    public static function responseSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'capability' => [
                    'type' => 'string',
                    'enum' => ['database', 'ui_help', 'medical', 'reject'],
                ],
                'confidence' => [
                    'type' => 'number',
                    'minimum' => 0,
                    'maximum' => 1,
                ],
                'reject_code' => [
                    'anyOf' => [
                        [
                            'type' => 'string',
                            'enum' => self::rejectCodeValues(),
                        ],
                        ['type' => 'null'],
                    ],
                ],
            ],
            'required' => ['capability', 'confidence', 'reject_code'],
        ];
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    public static function fromDecoded(array $decoded): CapabilityRouteResult
    {
        $capabilityRaw = $decoded['capability'] ?? null;
        $confidenceRaw = $decoded['confidence'] ?? null;

        if (! is_string($capabilityRaw) || ! is_numeric($confidenceRaw)) {
            throw new GeminiInteractionException('Capability router JSON missing capability or confidence.');
        }

        $capability = CopilotCapability::tryFromRouterValue($capabilityRaw);

        if ($capability === null) {
            throw new GeminiInteractionException('Capability router returned an unknown capability.');
        }

        $confidence = (float) $confidenceRaw;

        if ($confidence < 0.0 || $confidence > 1.0) {
            throw new GeminiInteractionException('Capability router confidence out of range.');
        }

        $rejectCode = null;
        $rejectRaw = $decoded['reject_code'] ?? null;

        if (is_string($rejectRaw) && trim($rejectRaw) !== '' && strtolower(trim($rejectRaw)) !== 'null') {
            $rejectCode = RejectCode::tryFromRouterValue($rejectRaw);
        }

        return new CapabilityRouteResult($capability, $confidence, $rejectCode);
    }

    public static function fromJsonString(string $text): CapabilityRouteResult
    {
        $text = trim($text);

        if ($text === '') {
            throw new GeminiInteractionException('Capability router response contained no output text.');
        }

        $decoded = self::decodeJsonObject($text);

        if (! is_array($decoded)) {
            throw new GeminiInteractionException('Capability router output was not valid JSON.');
        }

        return self::fromDecoded($decoded);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decodeJsonObject(string $text): ?array
    {
        $decoded = json_decode($text, true);

        if (is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/us', $text, $matches) === 1) {
            $decoded = json_decode($matches[1], true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        if ($start !== false && $end !== false && $end > $start) {
            $decoded = json_decode(substr($text, $start, $end - $start + 1), true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function rejectCodeValues(): array
    {
        return array_map(
            static fn (RejectCode $code): string => $code->value,
            RejectCode::cases(),
        );
    }
}
