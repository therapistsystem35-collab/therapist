<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\ToolDomainRouteResult;
use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolDomainRouteSource;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;

/**
 * Tiny JSON domain router prompt (manifest descriptions only — no tool schemas).
 */
final class ParseToolDomainRoute
{
    public static function systemInstruction(): string
    {
        $catalog = ToolDomainManifest::routerCatalog();

        return <<<PROMPT
TheraLink Copilot tool-domain router. Pick one domain for the therapist message.
Domains:
{$catalog}
general: use only when none of the above clearly fits.
JSON only (no markdown): {"domain":"patients|appointments|sessions|exercises|statistics|reports|account|general","confidence":0-1}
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
                'domain' => [
                    'type' => 'string',
                    'enum' => array_map(
                        static fn (ToolDomain $d): string => $d->value,
                        ToolDomain::cases(),
                    ),
                ],
                'confidence' => [
                    'type' => 'number',
                    'minimum' => 0,
                    'maximum' => 1,
                ],
            ],
            'required' => ['domain', 'confidence'],
        ];
    }

    public static function fromDecoded(array $decoded): ToolDomainRouteResult
    {
        $domainRaw = $decoded['domain'] ?? null;
        $confidenceRaw = $decoded['confidence'] ?? null;

        if (! is_string($domainRaw) || ! is_numeric($confidenceRaw)) {
            throw new GeminiInteractionException('Tool domain router JSON missing domain or confidence.');
        }

        $domain = ToolDomain::tryFromRouterValue($domainRaw);

        if ($domain === null) {
            throw new GeminiInteractionException('Tool domain router returned an unknown domain.');
        }

        $confidence = max(0.0, min(1.0, (float) $confidenceRaw));

        return new ToolDomainRouteResult(
            domain: $domain,
            confidence: $confidence,
            source: ToolDomainRouteSource::Llm,
        );
    }

    public static function fromAssistantText(string $text): ToolDomainRouteResult
    {
        $text = trim($text);

        if ($text === '') {
            throw new GeminiInteractionException('Tool domain router returned empty text.');
        }

        if (preg_match('/\{.*\}/s', $text, $matches) === 1) {
            $text = $matches[0];
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            throw new GeminiInteractionException('Tool domain router returned non-JSON text.');
        }

        return self::fromDecoded($decoded);
    }
}
