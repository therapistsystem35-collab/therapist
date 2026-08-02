<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant;

use App\Domains\AiAssistant\Capabilities\Database\DatabaseCapability;
use App\Domains\AiAssistant\Capabilities\Database\DatabaseToolRegistry;
use App\Domains\AiAssistant\Capabilities\MedicalCapability;
use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\Capabilities\UiHelpCapability;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Repositories\IAiAssistantTurnLogRepository;
use App\Domains\AiAssistant\Interface\Services\IAiOrchestrator;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Orchestrator\AiOrchestrator;
use App\Domains\AiAssistant\Repositories\AiAssistantTurnLogRepository;
use App\Domains\AiAssistant\Support\CloudflareWorkersAiClient;
use App\Domains\AiAssistant\Support\FailoverLlmClient;
use App\Domains\AiAssistant\Support\GeminiInteractionsClient;
use App\Domains\AiAssistant\Support\LlmUsageAccumulator;
use App\Domains\AiAssistant\Support\OpenRouterChatClient;
use App\Domains\AiAssistant\Support\OpenRouterConversationStore;
use App\Domains\AiAssistant\Tools\Appointments\GetMissedAppointmentsTool;
use App\Domains\AiAssistant\Tools\Appointments\GetTodayAppointmentsTool;
use App\Domains\AiAssistant\Tools\Appointments\GetUpcomingAppointmentsTool;
use App\Domains\AiAssistant\Tools\Appointments\SearchAppointmentsTool;
use App\Domains\AiAssistant\Tools\Exercises\ExerciseCountTool;
use App\Domains\AiAssistant\Tools\Exercises\GetAssignedExercisesTool;
use App\Domains\AiAssistant\Tools\Exercises\GetExerciseTool;
use App\Domains\AiAssistant\Tools\Exercises\SearchExercisesTool;
use App\Domains\AiAssistant\Tools\Finance\GetIncomeSummaryTool;
use App\Domains\AiAssistant\Tools\Patients\GetDiagnosisTool;
use App\Domains\AiAssistant\Tools\Patients\GetPatientSummaryTool;
use App\Domains\AiAssistant\Tools\Patients\GetPatientTool;
use App\Domains\AiAssistant\Tools\Patients\GetTreatmentPlanTool;
use App\Domains\AiAssistant\Tools\Patients\ListPatientCasesTool;
use App\Domains\AiAssistant\Tools\Patients\ListPendingFollowUpsTool;
use App\Domains\AiAssistant\Tools\Patients\SearchPatientsTool;
use App\Domains\AiAssistant\Tools\Reports\GetProgressSummaryTool;
use App\Domains\AiAssistant\Tools\Sessions\GetLastSessionTool;
use App\Domains\AiAssistant\Tools\Sessions\GetPatientSessionsTool;
use App\Domains\AiAssistant\Tools\Sessions\GetSessionSummaryTool;
use App\Domains\AiAssistant\Tools\Statistics\AppointmentCountTool;
use App\Domains\AiAssistant\Tools\Statistics\AttendanceRateTool;
use App\Domains\AiAssistant\Tools\Statistics\CaseCountTool;
use App\Domains\AiAssistant\Tools\Statistics\CommonBodyAreasTool;
use App\Domains\AiAssistant\Tools\Statistics\GetPracticeStatsTool;
use App\Domains\AiAssistant\Tools\Statistics\PatientCountTool;
use App\Domains\AiAssistant\Tools\Subscriptions\GetSubscriptionTool;
use App\Domains\AiAssistant\Tools\Templates\ListTemplatesTool;
use Illuminate\Support\ServiceProvider;

final class AiAssistantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OpenRouterConversationStore::class);
        $this->app->singleton(Support\AiAssistantToolProgress::class);
        $this->app->singleton(LlmUsageAccumulator::class);
        $this->app->bind(IAiAssistantTurnLogRepository::class, AiAssistantTurnLogRepository::class);

        // Provider switch / failover: Cloudflare → OpenRouter → Gemini by default.
        $this->app->bind(IGeminiInteractionsClient::class, function ($app): IGeminiInteractionsClient {
            $provider = (string) config('ai-assistant.provider', 'failover');

            return match ($provider) {
                'cloudflare' => $app->make(CloudflareWorkersAiClient::class),
                'openrouter' => $app->make(OpenRouterChatClient::class),
                'gemini' => $app->make(GeminiInteractionsClient::class),
                default => $this->makeFailoverClient($app),
            };
        });

        $this->app->singleton(DatabaseToolRegistry::class, function ($app): DatabaseToolRegistry {
            return new DatabaseToolRegistry([
                $app->make(PatientCountTool::class),
                $app->make(CaseCountTool::class),
                $app->make(AppointmentCountTool::class),
                $app->make(AttendanceRateTool::class),
                $app->make(CommonBodyAreasTool::class),
                $app->make(GetPracticeStatsTool::class),
                $app->make(GetTodayAppointmentsTool::class),
                $app->make(SearchAppointmentsTool::class),
                $app->make(GetUpcomingAppointmentsTool::class),
                $app->make(GetMissedAppointmentsTool::class),
                $app->make(SearchPatientsTool::class),
                $app->make(GetPatientTool::class),
                $app->make(GetPatientSummaryTool::class),
                $app->make(ListPatientCasesTool::class),
                $app->make(ListPendingFollowUpsTool::class),
                $app->make(GetDiagnosisTool::class),
                $app->make(GetTreatmentPlanTool::class),
                $app->make(GetPatientSessionsTool::class),
                $app->make(GetLastSessionTool::class),
                $app->make(GetSessionSummaryTool::class),
                $app->make(ExerciseCountTool::class),
                $app->make(SearchExercisesTool::class),
                $app->make(GetExerciseTool::class),
                $app->make(GetAssignedExercisesTool::class),
                $app->make(GetProgressSummaryTool::class),
                $app->make(GetSubscriptionTool::class),
                $app->make(GetIncomeSummaryTool::class),
                $app->make(ListTemplatesTool::class),
            ]);
        });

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

    private function makeFailoverClient(\Illuminate\Contracts\Foundation\Application $app): FailoverLlmClient
    {
        /** @var list<string> $order */
        $order = config('ai-assistant.failover_order', ['cloudflare', 'openrouter', 'gemini']);
        $clients = [];

        foreach ($order as $name) {
            if (! is_string($name) || $name === '') {
                continue;
            }

            if (! $this->providerHasCredentials($name)) {
                continue;
            }

            $clients[$name] = match ($name) {
                'cloudflare' => $app->make(CloudflareWorkersAiClient::class),
                'openrouter' => $app->make(OpenRouterChatClient::class),
                'gemini' => $app->make(GeminiInteractionsClient::class),
                default => null,
            };

            if ($clients[$name] === null) {
                unset($clients[$name]);
            }
        }

        return new FailoverLlmClient($clients);
    }

    private function providerHasCredentials(string $name): bool
    {
        return match ($name) {
            'cloudflare' => (string) config('ai-assistant.cloudflare.api_key', '') !== ''
                && (string) config('ai-assistant.cloudflare.account_id', '') !== '',
            'openrouter' => (string) config('ai-assistant.openrouter.api_key', '') !== '',
            'gemini' => (string) config('ai-assistant.gemini.api_key', '') !== '',
            default => false,
        };
    }
}
