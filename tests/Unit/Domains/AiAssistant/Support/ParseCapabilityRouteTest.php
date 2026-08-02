<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\RejectCode;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Support\ParseCapabilityRoute;

it('parses route JSON with reject_code', function (): void {
    $route = ParseCapabilityRoute::fromDecoded([
        'capability' => 'reject',
        'confidence' => 0.97,
        'reject_code' => 'weather',
    ]);

    expect($route->capability)->toBe(CopilotCapability::Reject)
        ->and($route->confidence)->toBe(0.97)
        ->and($route->rejectCode)->toBe(RejectCode::Weather);
});

it('parses route JSON without reject_code as other_offtopic for reject', function (): void {
    $route = ParseCapabilityRoute::fromDecoded([
        'capability' => 'reject',
        'confidence' => 0.9,
    ]);

    expect($route->rejectCode)->toBe(RejectCode::OtherOfftopic);
});

it('maps invalid reject_code to other_offtopic', function (): void {
    $route = ParseCapabilityRoute::fromDecoded([
        'capability' => 'reject',
        'confidence' => 0.88,
        'reject_code' => 'not_a_real_code',
    ]);

    expect($route->rejectCode)->toBe(RejectCode::OtherOfftopic);
});

it('strips reject_code when capability is not reject', function (): void {
    $route = ParseCapabilityRoute::fromDecoded([
        'capability' => 'database',
        'confidence' => 0.95,
        'reject_code' => 'weather',
    ]);

    expect($route->capability)->toBe(CopilotCapability::Database)
        ->and($route->rejectCode)->toBeNull();
});

it('parses null reject_code for non-reject capabilities', function (): void {
    $route = ParseCapabilityRoute::fromJsonString(
        '{"capability":"ui_help","confidence":0.8,"reject_code":null}',
    );

    expect($route->capability)->toBe(CopilotCapability::UiHelp)
        ->and($route->rejectCode)->toBeNull();
});

it('extracts router JSON from markdown or surrounding prose', function (): void {
    $route = ParseCapabilityRoute::fromJsonString(
        "Sure.\n```json\n{\"capability\":\"database\",\"confidence\":0.93,\"reject_code\":null}\n```\n",
    );

    expect($route->capability)->toBe(CopilotCapability::Database)
        ->and($route->confidence)->toBe(0.93);
});

it('throws when capability or confidence is missing', function (): void {
    expect(fn () => ParseCapabilityRoute::fromDecoded(['capability' => 'reject']))
        ->toThrow(GeminiInteractionException::class);
});

it('round-trips each gold-set labeled example via mocked router JSON', function (): void {
    /** @var list<array{message: string, capability: string, reject_code: ?string}> $rows */
    $rows = require __DIR__.'/../Orchestrator/routing_gold_set.php';

    expect(count($rows))->toBeGreaterThanOrEqual(30);

    $seenRejectCodes = [];

    foreach ($rows as $row) {
        $payload = [
            'capability' => $row['capability'],
            'confidence' => 0.95,
            'reject_code' => $row['reject_code'],
        ];

        $route = ParseCapabilityRoute::fromDecoded($payload);

        expect($route->capability->value)->toBe($row['capability']);

        if ($row['capability'] === 'reject') {
            expect($route->rejectCode)->not->toBeNull()
                ->and($route->rejectCode->value)->toBe($row['reject_code'] ?? RejectCode::OtherOfftopic->value);
            $seenRejectCodes[$route->rejectCode->value] = true;
        } else {
            expect($route->rejectCode)->toBeNull();
        }
    }

    foreach (RejectCode::cases() as $code) {
        expect($seenRejectCodes)->toHaveKey($code->value);
    }
});

it('CapabilityRouteResult defaults reject code for reject capability', function (): void {
    $route = new CapabilityRouteResult(CopilotCapability::Reject, 0.5);

    expect($route->rejectCode)->toBe(RejectCode::OtherOfftopic);
});
