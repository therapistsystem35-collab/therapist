<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\DatabaseCapability;
use App\Domains\AiAssistant\Capabilities\MedicalCapability;
use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\Capabilities\UiHelpCapability;
use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Orchestrator\AiOrchestrator;

function aiAssistantMakeOrchestrator(IGeminiInteractionsClient $gemini): AiOrchestrator
{
    return new AiOrchestrator(
        gemini: $gemini,
        capabilities: [
            CopilotCapability::Database->value => new DatabaseCapability,
            CopilotCapability::UiHelp->value => new UiHelpCapability,
            CopilotCapability::Medical->value => new MedicalCapability,
            CopilotCapability::Reject->value => new RejectCapability,
        ],
    );
}

function aiAssistantMessageData(string $message = 'test'): CopilotMessageData
{
    return new CopilotMessageData(
        therapistId: 1,
        message: $message,
        pageClass: 'App\\Filament\\Physio\\Pages\\Dashboard',
        patientMode: false,
    );
}

it('dispatches to database stub capability', function (): void {
    config(['ai-assistant.min_route_confidence' => 0.5]);

    $gemini = Mockery::mock(IGeminiInteractionsClient::class);
    $gemini->shouldReceive('routeCapability')
        ->once()
        ->andReturn(new CapabilityRouteResult(CopilotCapability::Database, 0.98));

    $reply = aiAssistantMakeOrchestrator($gemini)->handle(aiAssistantMessageData('How many patients?'));

    expect($reply->capability)->toBe(CopilotCapability::Database)
        ->and($reply->text)->toContain('Phase 2');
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
