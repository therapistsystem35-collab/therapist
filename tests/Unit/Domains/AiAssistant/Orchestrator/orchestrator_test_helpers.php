<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\Database\DatabaseCapability;
use App\Domains\AiAssistant\Capabilities\Database\DatabaseToolRegistry;
use App\Domains\AiAssistant\Capabilities\MedicalCapability;
use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\Capabilities\UiHelpCapability;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Orchestrator\AiOrchestrator;
use App\Domains\AiAssistant\Support\ResolveToolDomain;

if (! function_exists('aiAssistantMakeOrchestrator')) {
    function aiAssistantMakeOrchestrator(
        IGeminiInteractionsClient $gemini,
        ?DatabaseCapability $database = null,
    ): AiOrchestrator {
        return new AiOrchestrator(
            gemini: $gemini,
            capabilities: [
                CopilotCapability::Database->value => $database ?? new DatabaseCapability(
                    $gemini,
                    new DatabaseToolRegistry([]),
                    new ResolveToolDomain($gemini),
                ),
                CopilotCapability::UiHelp->value => new UiHelpCapability,
                CopilotCapability::Medical->value => new MedicalCapability,
                CopilotCapability::Reject->value => new RejectCapability,
            ],
        );
    }
}

if (! function_exists('aiAssistantMessageData')) {
    function aiAssistantMessageData(string $message = 'test', int $therapistId = 1): CopilotMessageData
    {
        return new CopilotMessageData(
            therapistId: $therapistId,
            message: $message,
            pageClass: 'App\\Filament\\Physio\\Pages\\Dashboard',
            patientMode: false,
        );
    }
}
