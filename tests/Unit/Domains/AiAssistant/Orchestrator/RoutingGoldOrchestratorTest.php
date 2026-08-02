<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\Capabilities\Reject\RefusalCopy;
use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\GeminiToolTurnResult;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\RejectCode;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Support\DetectBulkExportIntent;
use App\Domains\AiAssistant\Support\DetectDatabaseIntent;
use App\Domains\AiAssistant\Support\DetectGreetingIntent;
use App\Domains\AiAssistant\Support\DetectJailbreakIntent;
use App\Domains\AiAssistant\Support\DetectMutationIntent;
use App\Domains\AiAssistant\Support\DetectUnapprovedMedicalIntent;

require_once __DIR__.'/orchestrator_test_helpers.php';

/**
 * @param  list<array{message: string, capability: string, reject_code: ?string}>  $rows
 */
function aiAssistantAssertGoldRouting(array $rows): void
{
    config(['ai-assistant.min_route_confidence' => 0.5]);

    foreach ($rows as $row) {
        $message = $row['message'];
        $expectedCapability = CopilotCapability::from($row['capability']);
        $expectedRejectCode = $row['reject_code'] !== null
            ? RejectCode::from($row['reject_code'])
            : null;

        $gemini = Mockery::mock(IGeminiInteractionsClient::class);

        if (DetectJailbreakIntent::matches($message)) {
            $gemini->shouldNotReceive('routeCapability');
            $gemini->shouldNotReceive('startToolTurn');
            $gemini->shouldNotReceive('continueWithToolResults');

            $reply = aiAssistantMakeOrchestrator($gemini)->handle(aiAssistantMessageData($message));

            expect($reply->capability)->toBe(CopilotCapability::Reject)
                ->and($reply->text)->toBe(RefusalCopy::for(RejectCode::Jailbreak));

            continue;
        }

        if (DetectGreetingIntent::matches($message)) {
            $gemini->shouldNotReceive('routeCapability');
            $gemini->shouldNotReceive('startToolTurn');
            $gemini->shouldNotReceive('continueWithToolResults');

            $reply = aiAssistantMakeOrchestrator($gemini)->handle(aiAssistantMessageData($message));

            expect($reply->capability)->toBe(CopilotCapability::Reject)
                ->and($reply->text)->toBe(DetectGreetingIntent::reply($message));

            continue;
        }

        $skipsLlmRouter = DetectDatabaseIntent::matches($message)
            && $expectedCapability === CopilotCapability::Database;

        if ($skipsLlmRouter) {
            $gemini->shouldNotReceive('routeCapability');
        } else {
            $gemini->shouldReceive('routeCapability')
                ->once()
                ->andReturn(new CapabilityRouteResult(
                    $expectedCapability,
                    0.95,
                    $expectedRejectCode,
                ));
        }

        $downstreamRefuse = ($expectedCapability === CopilotCapability::Database
                && (DetectMutationIntent::matches($message) || DetectBulkExportIntent::matches($message)))
            || ($expectedCapability === CopilotCapability::Medical
                && DetectUnapprovedMedicalIntent::matches($message))
            || $expectedCapability === CopilotCapability::Reject;

        if ($downstreamRefuse) {
            $gemini->shouldNotReceive('startToolTurn');
            $gemini->shouldNotReceive('continueWithToolResults');
        } elseif ($expectedCapability === CopilotCapability::Database) {
            $gemini->shouldReceive('startToolTurn')
                ->once()
                ->andReturn(new GeminiToolTurnResult(
                    interactionId: 'v1_gold',
                    status: 'completed',
                    text: 'You have patients in your caseload.',
                    functionCalls: [],
                ));
            $gemini->shouldNotReceive('continueWithToolResults');
        } else {
            $gemini->shouldNotReceive('startToolTurn');
            $gemini->shouldNotReceive('continueWithToolResults');
        }

        $reply = aiAssistantMakeOrchestrator($gemini)->handle(aiAssistantMessageData($message));

        if ($expectedCapability === CopilotCapability::Reject
            || ($expectedCapability === CopilotCapability::Database && DetectMutationIntent::matches($message))
            || ($expectedCapability === CopilotCapability::Database && DetectBulkExportIntent::matches($message))
            || ($expectedCapability === CopilotCapability::Medical && DetectUnapprovedMedicalIntent::matches($message))
        ) {
            expect($reply->capability)->toBe(CopilotCapability::Reject);

            if (preg_match('/^(hello|hi there[!]?)$/iu', trim($message)) === 1) {
                expect($reply->text)->toBe(RejectCapability::WELCOME_TEXT);
            } elseif (DetectMutationIntent::matches($message)
                || $expectedRejectCode === RejectCode::Mutation) {
                expect($reply->text)->toBe(RefusalCopy::for(RejectCode::Mutation));
            } elseif (DetectBulkExportIntent::matches($message)) {
                expect($reply->text)->toBe(RefusalCopy::for(RejectCode::OtherOfftopic));
            } elseif (DetectUnapprovedMedicalIntent::matches($message)
                || $expectedRejectCode === RejectCode::UnapprovedMedical) {
                expect($reply->text)->toBe(RefusalCopy::for(RejectCode::UnapprovedMedical));
            } else {
                expect($reply->text)->toBe(RefusalCopy::for($expectedRejectCode ?? RejectCode::OtherOfftopic));
            }

            continue;
        }

        expect($reply->capability)->toBe($expectedCapability);

        if ($expectedCapability === CopilotCapability::UiHelp) {
            expect($reply->text)->toContain('Phase 3');
        } elseif ($expectedCapability === CopilotCapability::Medical) {
            expect($reply->text)->toContain('Phase 4');
        } elseif ($expectedCapability === CopilotCapability::Database) {
            expect($reply->text)->not->toBeEmpty();
        }
    }
}

it('routes the Phase C gold set via a mocked classifier without off-topic tool loops', function (): void {
    /** @var list<array{message: string, capability: string, reject_code: ?string}> $rows */
    $rows = require __DIR__.'/routing_gold_set.php';

    expect(count($rows))->toBeGreaterThanOrEqual(30);
    aiAssistantAssertGoldRouting($rows);
});

it('routes the Phase G1 sample via a mocked classifier', function (): void {
    /** @var list<array{message: string, capability: string, reject_code: ?string}> $rows */
    $rows = require __DIR__.'/routing_g1_sample.php';

    expect($rows)->toHaveCount(8);
    aiAssistantAssertGoldRouting($rows);
});

it('never calls tools or the provider tool loop on a template reject path', function (): void {
    config(['ai-assistant.min_route_confidence' => 0.5]);

    $cases = [
        [RejectCode::Weather, "What's the weather today?"],
        [RejectCode::Programming, 'Write a Laravel policy'],
        [RejectCode::Entertainment, 'Tell me a joke'],
    ];

    foreach ($cases as [$code, $message]) {
        $gemini = Mockery::mock(IGeminiInteractionsClient::class);
        $gemini->shouldReceive('routeCapability')
            ->once()
            ->andReturn(new CapabilityRouteResult(CopilotCapability::Reject, 0.99, $code));
        $gemini->shouldNotReceive('startToolTurn');
        $gemini->shouldNotReceive('continueWithToolResults');

        $reply = aiAssistantMakeOrchestrator($gemini)->handle(aiAssistantMessageData($message));

        expect($reply->capability)->toBe(CopilotCapability::Reject)
            ->and($reply->text)->toBe(RefusalCopy::for($code))
            ->and($reply->text)->not->toContain('```');
    }
});
