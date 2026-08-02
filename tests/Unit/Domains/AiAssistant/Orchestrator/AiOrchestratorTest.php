<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\Database\DatabaseCapability;
use App\Domains\AiAssistant\Capabilities\Database\DatabaseToolRegistry;
use App\Domains\AiAssistant\Capabilities\MedicalCapability;
use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\Capabilities\UiHelpCapability;
use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\GeminiToolTurnResult;
use App\Domains\AiAssistant\DTO\ToolCallData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Orchestrator\AiOrchestrator;
use App\Domains\AiAssistant\Tools\Statistics\PatientCountTool;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function aiAssistantMakeOrchestrator(
    IGeminiInteractionsClient $gemini,
    ?DatabaseCapability $database = null,
): AiOrchestrator {
    return new AiOrchestrator(
        gemini: $gemini,
        capabilities: [
            CopilotCapability::Database->value => $database ?? new DatabaseCapability($gemini, new DatabaseToolRegistry([])),
            CopilotCapability::UiHelp->value => new UiHelpCapability,
            CopilotCapability::Medical->value => new MedicalCapability,
            CopilotCapability::Reject->value => new RejectCapability,
        ],
    );
}

function aiAssistantMessageData(string $message = 'test', int $therapistId = 1): CopilotMessageData
{
    return new CopilotMessageData(
        therapistId: $therapistId,
        message: $message,
        pageClass: 'App\\Filament\\Physio\\Pages\\Dashboard',
        patientMode: false,
    );
}

it('dispatches to database capability and answers via patientCount tool', function (): void {
    config(['ai-assistant.min_route_confidence' => 0.5]);

    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();
    $this->actingAs($user);

    $list = Mockery::mock(IPhysioPatientListService::class);
    $list->shouldReceive('countOpenCasesForTherapist')
        ->once()
        ->with((int) $user->id)
        ->andReturn(12);

    $registry = new DatabaseToolRegistry([new PatientCountTool($list)]);

    $gemini = Mockery::mock(IGeminiInteractionsClient::class);
    $gemini->shouldReceive('routeCapability')
        ->once()
        ->andReturn(new CapabilityRouteResult(CopilotCapability::Database, 0.98));
    $gemini->shouldReceive('startToolTurn')
        ->once()
        ->andReturn(new GeminiToolTurnResult(
            interactionId: 'v1_tools',
            status: 'requires_action',
            text: null,
            functionCalls: [
                new ToolCallData('call_1', 'patientCount', ['status' => 'active']),
            ],
        ));
    $gemini->shouldReceive('continueWithToolResults')
        ->once()
        ->andReturn(new GeminiToolTurnResult(
            interactionId: 'v1_tools_2',
            status: 'completed',
            text: 'You have 12 active patients.',
            functionCalls: [],
        ));

    $database = new DatabaseCapability($gemini, $registry);
    $reply = aiAssistantMakeOrchestrator($gemini, $database)->handle(
        aiAssistantMessageData('How many active patients?', (int) $user->id),
    );

    expect($reply->capability)->toBe(CopilotCapability::Database)
        ->and($reply->text)->toContain('12');
});

it('dispatches to ui help stub capability', function (): void {
    config(['ai-assistant.min_route_confidence' => 0.5]);

    $gemini = Mockery::mock(IGeminiInteractionsClient::class);
    $gemini->shouldReceive('routeCapability')
        ->once()
        ->andReturn(new CapabilityRouteResult(CopilotCapability::UiHelp, 0.9));

    $reply = aiAssistantMakeOrchestrator($gemini)->handle(aiAssistantMessageData('How do I create a case?'));

    expect($reply->capability)->toBe(CopilotCapability::UiHelp)
        ->and($reply->text)->toContain('Phase 3');
});

it('dispatches to medical stub capability', function (): void {
    config(['ai-assistant.min_route_confidence' => 0.5]);

    $gemini = Mockery::mock(IGeminiInteractionsClient::class);
    $gemini->shouldReceive('routeCapability')
        ->once()
        ->andReturn(new CapabilityRouteResult(CopilotCapability::Medical, 0.85));

    $reply = aiAssistantMakeOrchestrator($gemini)->handle(aiAssistantMessageData('Explain tennis elbow'));

    expect($reply->capability)->toBe(CopilotCapability::Medical)
        ->and($reply->text)->toContain('Phase 4');
});

it('dispatches to reject capability', function (): void {
    config(['ai-assistant.min_route_confidence' => 0.5]);

    $gemini = Mockery::mock(IGeminiInteractionsClient::class);
    $gemini->shouldReceive('routeCapability')
        ->once()
        ->andReturn(new CapabilityRouteResult(CopilotCapability::Reject, 0.99));

    $reply = aiAssistantMakeOrchestrator($gemini)->handle(aiAssistantMessageData('Who won the World Cup?'));

    expect($reply->capability)->toBe(CopilotCapability::Reject)
        ->and($reply->text)->toBe(RejectCapability::REFUSAL_TEXT);
});

it('falls back to reject when confidence is below threshold', function (): void {
    config(['ai-assistant.min_route_confidence' => 0.5]);

    $gemini = Mockery::mock(IGeminiInteractionsClient::class);
    $gemini->shouldReceive('routeCapability')
        ->once()
        ->andReturn(new CapabilityRouteResult(CopilotCapability::Database, 0.2));

    $reply = aiAssistantMakeOrchestrator($gemini)->handle(aiAssistantMessageData('maybe patients?'));

    expect($reply->capability)->toBe(CopilotCapability::Reject)
        ->and($reply->text)->toBe(RejectCapability::REFUSAL_TEXT);
});
