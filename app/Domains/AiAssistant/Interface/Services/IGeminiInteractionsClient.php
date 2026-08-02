<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Interface\Services;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\GeminiToolTurnResult;
use App\Domains\AiAssistant\DTO\ToolCallData;
use App\Domains\AiAssistant\DTO\ToolDomainRouteResult;

interface IGeminiInteractionsClient
{
    public function routeCapability(CopilotMessageData $data): CapabilityRouteResult;

    /**
     * Lightweight tool-domain router (manifest descriptions only — no tool schemas).
     */
    public function routeToolDomain(string $message): ToolDomainRouteResult;

    /**
     * Start a Database tool-calling interaction.
     *
     * @param  list<array<string, mixed>>  $tools  Gemini function declarations
     * @param  list<array{role: string, text: string}>  $history
     */
    public function startToolTurn(
        string $systemInstruction,
        string $userInput,
        array $tools,
        array $history = [],
    ): GeminiToolTurnResult;

    /**
     * Continue after executing function calls (previous_interaction_id).
     *
     * @param  list<array{call: ToolCallData, result: array<string, mixed>}>  $functionResults
     * @param  list<array<string, mixed>>  $tools
     */
    public function continueWithToolResults(
        string $previousInteractionId,
        array $functionResults,
        array $tools,
        string $systemInstruction,
    ): GeminiToolTurnResult;
}
