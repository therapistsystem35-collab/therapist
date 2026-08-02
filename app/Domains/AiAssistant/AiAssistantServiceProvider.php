<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant;

use App\Domains\AiAssistant\Capabilities\Database\DatabaseCapability;
use App\Domains\AiAssistant\Capabilities\Database\DatabaseToolRegistry;
use App\Domains\AiAssistant\Capabilities\MedicalCapability;
use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\Capabilities\UiHelpCapability;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IAiOrchestrator;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Orchestrator\AiOrchestrator;
use App\Domains\AiAssistant\Support\GeminiInteractionsClient;
use App\Domains\AiAssistant\Support\OpenRouterChatClient;
use App\Domains\AiAssistant\Support\OpenRouterConversationStore;
use App\Domains\AiAssistant\Tools\Appointments\GetMissedAppointmentsTool;
use App\Domains\AiAssistant\Tools\Appointments\GetTodayAppointmentsTool;
use App\Domains\AiAssistant\Tools\Appointments\GetUpcomingAppointmentsTool;
use App\Domains\AiAssistant\Tools\Appointments\SearchAppointmentsTool;
use App\Domains\AiAssistant\Tools\Exercises\GetAssignedExercisesTool;
use App\Domains\AiAssistant\Tools\Exercises\GetExerciseTool;
use App\Domains\AiAssistant\Tools\Exercises\SearchExercisesTool;
use App\Domains\AiAssistant\Tools\Patients\GetDiagnosisTool;
use App\Domains\AiAssistant\Tools\Patients\GetPatientSummaryTool;
use App\Domains\AiAssistant\Tools\Patients\GetPatientTool;
use App\Domains\AiAssistant\Tools\Patients\GetTreatmentPlanTool;
use App\Domains\AiAssistant\Tools\Patients\SearchPatientsTool;
use App\Domains\AiAssistant\Tools\Reports\GetProgressSummaryTool;
use App\Domains\AiAssistant\Tools\Sessions\GetLastSessionTool;
use App\Domains\AiAssistant\Tools\Sessions\GetPatientSessionsTool;
use App\Domains\AiAssistant\Tools\Sessions\GetSessionSummaryTool;
use App\Domains\AiAssistant\Tools\Statistics\AppointmentCountTool;
use App\Domains\AiAssistant\Tools\Statistics\AttendanceRateTool;
use App\Domains\AiAssistant\Tools\Statistics\CommonBodyAreasTool;
use App\Domains\AiAssistant\Tools\Statistics\PatientCountTool;
use Illuminate\Support\ServiceProvider;

final class AiAssistantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OpenRouterConversationStore::class);
        $this->app->singleton(Support\AiAssistantToolProgress::class);

        // Provider switch: OpenRouter (default) or Gemini Interactions (kept for later).
        // Set AI_ASSISTANT_PROVIDER=gemini to re-enable GeminiInteractionsClient.
        $this->app->bind(IGeminiInteractionsClient::class, function ($app): IGeminiInteractionsClient {
            return match ((string) config('ai-assistant.provider', 'openrouter')) {
                'gemini' => $app->make(GeminiInteractionsClient::class),
                default => $app->make(OpenRouterChatClient::class),
            };
        });

        $this->app->singleton(DatabaseToolRegistry::class, function ($app): DatabaseToolRegistry {
            return new DatabaseToolRegistry([
                $app->make(PatientCountTool::class),
                $app->make(AppointmentCountTool::class),
                $app->make(AttendanceRateTool::class),
                $app->make(CommonBodyAreasTool::class),
                $app->make(GetTodayAppointmentsTool::class),
                $app->make(SearchAppointmentsTool::class),
                $app->make(GetUpcomingAppointmentsTool::class),
                $app->make(GetMissedAppointmentsTool::class),
                $app->make(SearchPatientsTool::class),
                $app->make(GetPatientTool::class),
                $app->make(GetPatientSummaryTool::class),
                $app->make(GetDiagnosisTool::class),
                $app->make(GetTreatmentPlanTool::class),
                $app->make(GetPatientSessionsTool::class),
                $app->make(GetLastSessionTool::class),
                $app->make(GetSessionSummaryTool::class),
                $app->make(SearchExercisesTool::class),
                $app->make(GetExerciseTool::class),
                $app->make(GetAssignedExercisesTool::class),
                $app->make(GetProgressSummaryTool::class),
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
}
