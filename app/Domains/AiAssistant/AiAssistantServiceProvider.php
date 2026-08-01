<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant;

use App\Domains\AiAssistant\Capabilities\DatabaseCapability;
use App\Domains\AiAssistant\Capabilities\MedicalCapability;
use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\Capabilities\UiHelpCapability;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IAiOrchestrator;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Orchestrator\AiOrchestrator;
use App\Domains\AiAssistant\Support\GeminiInteractionsClient;
use Illuminate\Support\ServiceProvider;

final class AiAssistantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IGeminiInteractionsClient::class, GeminiInteractionsClient::class);

        $this->app->singleton(IAiOrchestrator::class, function ($app): AiOrchestrator {
            $capabilities = [
                CopilotCapability::Database->value => $app->make(DatabaseCapability::class),
                CopilotCapability::UiHelp->value => $app->make(UiHelpCapability::class),
                CopilotCapability::Medical->value => $app->make(MedicalCapability::class),
                CopilotCapability::Reject->value => $app->make(RejectCapability::class),
            ];

            return new AiOrchestrator(
                gemini: $app->make(IGeminiInteractionsClient::class),
                capabilities: $capabilities,
            );
        });
    }
}
