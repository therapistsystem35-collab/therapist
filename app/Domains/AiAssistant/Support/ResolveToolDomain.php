<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\ToolDomainRouteResult;
use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolDomainRouteSource;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;

/**
 * Rules first; optional tiny LLM domain router when rules miss.
 */
final class ResolveToolDomain
{
    private const float MIN_LLM_CONFIDENCE = 0.5;

    public function __construct(
        private readonly IGeminiInteractionsClient $llm,
    ) {}

    public function resolve(string $message): ToolDomainRouteResult
    {
        $rules = DetectToolDomain::match($message);

        if ($rules !== null) {
            return $rules;
        }

        try {
            $llm = $this->llm->routeToolDomain($message);

            if ($llm->confidence < self::MIN_LLM_CONFIDENCE) {
                return new ToolDomainRouteResult(
                    domain: ToolDomain::General,
                    confidence: $llm->confidence,
                    source: ToolDomainRouteSource::Fallback,
                );
            }

            return $llm;
        } catch (GeminiInteractionException $e) {
            AiAssistantDebug::step('tool_domain.llm_failed', [
                'message' => $e->getMessage(),
            ]);

            return new ToolDomainRouteResult(
                domain: ToolDomain::General,
                confidence: 0.0,
                source: ToolDomainRouteSource::Fallback,
            );
        }
    }
}
