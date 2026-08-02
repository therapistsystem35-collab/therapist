<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\GeminiToolTurnResult;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolProfile;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Support\DetectAskShape;
use App\Domains\AiAssistant\Support\DetectGreetingIntent;
use App\Domains\AiAssistant\Support\DetectToolProfile;
use App\Domains\AiAssistant\Support\ExpandFollowUpMessage;

require_once dirname(__DIR__).'/Orchestrator/orchestrator_test_helpers.php';

it('detects greetings and returns short copy', function (): void {
    expect(DetectGreetingIntent::matches('hi'))->toBeTrue()
        ->and(DetectGreetingIntent::reply('hi'))->toBe('Hi! Ask about patients, appointments, or sessions.')
        ->and(DetectGreetingIntent::reply('thanks'))->toBe('You’re welcome.')
        ->and(DetectGreetingIntent::reply('bye'))->toBe('Bye!');
});

it('short-circuits greetings in the orchestrator without calling the LLM router', function (): void {
    $gemini = Mockery::mock(IGeminiInteractionsClient::class);
    $gemini->shouldNotReceive('routeCapability');
    $gemini->shouldNotReceive('startToolTurn');

    $reply = aiAssistantMakeOrchestrator($gemini)->handle(aiAssistantMessageData('hi'));

    expect($reply->capability)->toBe(CopilotCapability::Reject)
        ->and($reply->text)->toBe('Hi! Ask about patients, appointments, or sessions.');
});

it('still expands sure/ok affirmations when history exists', function (): void {
    $gemini = Mockery::mock(IGeminiInteractionsClient::class);
    $gemini->shouldNotReceive('routeCapability');
    $gemini->shouldReceive('startToolTurn')
        ->once()
        ->andReturn(new GeminiToolTurnResult(
            interactionId: 'test:1',
            status: 'completed',
            text: 'Case details…',
            functionCalls: [],
        ));

    $data = new CopilotMessageData(
        therapistId: 1,
        message: 'sure',
        pageClass: 'App\\Filament\\Physio\\Pages\\Dashboard',
        patientMode: false,
        history: [
            ['role' => 'user', 'text' => 'what cases patient P-0001 have?'],
            ['role' => 'assistant', 'text' => 'Would you like more details on this case?'],
        ],
    );

    $reply = aiAssistantMakeOrchestrator($gemini)->handle($data);

    expect($reply->capability)->toBe(CopilotCapability::Database);
});

it('treats count asks as basic toolbox candidates', function (): void {
    expect(DetectAskShape::wantsCount('how many patients do I have?'))->toBeTrue()
        ->and(DetectToolProfile::match('how many patients do I have?', ToolDomain::Patients))->toBe(ToolProfile::Basic);
});

it('keeps referential expand snippets short', function (): void {
    $long = str_repeat('x', 200);
    $history = [
        ['role' => 'user', 'text' => $long],
        ['role' => 'assistant', 'text' => $long],
    ];

    $expanded = ExpandFollowUpMessage::expand('what is his name?', $history);

    expect($expanded)->toContain('…')
        ->and($expanded)->toContain('Current question: what is his name?')
        ->and(substr_count($expanded, '…'))->toBeGreaterThanOrEqual(1);
});
