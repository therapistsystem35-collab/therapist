<?php

declare(strict_types=1);

use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Services\TypeSafeSystemOneClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'services.typesafe.key' => 'test-typesafe-key',
        'services.typesafe.base_url' => 'https://api.typesafe.ai/v1',
        'services.typesafe.model' => 'jev-latest',
    ]);
});

it('connects within 5 seconds and waits 60 for the answer', function (): void {
    $seen = [];
    Http::fake(function (Request $request, array $options) use (&$seen) {
        $seen = [$options['connect_timeout'], $options['timeout']];

        return Http::response(['answers' => ['q1' => true]]);
    });

    $json = app(TypeSafeSystemOneClient::class)->decide(['case' => 1], ['q1' => ['type' => 'boolean']]);

    expect($json['answers'])->toBe(['q1' => true])
        ->and($seen)->toBe([5, 60]);
});

it('stops calling after five failures in a row and fails at once with the usual error', function (): void {
    Http::fake(['*' => Http::failedConnection('Connection refused')]);
    $client = app(TypeSafeSystemOneClient::class);

    for ($i = 0; $i < 5; $i++) {
        try {
            $client->decide(['case' => 1], []);
        } catch (CaseAgentBriefCannotGenerateException) {
        }
    }

    Http::assertSentCount(5);

    expect(fn () => $client->decide(['case' => 1], []))
        ->toThrow(CaseAgentBriefCannotGenerateException::class, 'temporarily unavailable');

    Http::assertSentCount(5);
});

it('closes again after a success', function (): void {
    Http::fakeSequence()
        ->pushFailedConnection()
        ->push(['answers' => []])
        ->pushFailedConnection();
    $client = app(TypeSafeSystemOneClient::class);

    expect(fn () => $client->decide(['case' => 1], []))->toThrow(CaseAgentBriefCannotGenerateException::class, 'unavailable');
    expect($client->decide(['case' => 1], []))->toBe(['answers' => []]);
    expect(fn () => $client->decide(['case' => 1], []))->toThrow(CaseAgentBriefCannotGenerateException::class, 'The case brief service is unavailable.');
});
