<?php

declare(strict_types=1);

use App\Core\Logging\FilterApplyDebugLogger;
use Illuminate\Support\Facades\Log;

it('does not log when all queries are faster than the threshold', function (): void {
    putenv('SLOW_QUERY_MS=1000');
    $_ENV['SLOW_QUERY_MS'] = '1000';
    $_SERVER['SLOW_QUERY_MS'] = '1000';

    $logged = false;

    Log::listen(static function ($event) use (&$logged): void {
        if ($event->message === 'Slow query detected' && ($event->context['source'] ?? '') === 'filter_apply') {
            $logged = true;
        }
    });

    $logger = new FilterApplyDebugLogger;
    $loggedResult = $logger->logIfSlow([
        'screen' => 'test.screen',
        'conditions' => ['search' => '*'],
        'queries' => [
            ['sql' => 'select 1', 'bindings' => [], 'time_ms' => 12.5],
        ],
        'returned' => ['total' => 0],
    ]);

    expect($loggedResult)->toBeFalse()
        ->and($logged)->toBeFalse();
});

it('logs slow filter apply batches to logbull with source filter_apply', function (): void {
    putenv('SLOW_QUERY_MS=0');
    $_ENV['SLOW_QUERY_MS'] = '0';
    $_SERVER['SLOW_QUERY_MS'] = '0';

    $events = [];

    Log::listen(static function ($event) use (&$events): void {
        if ($event->message === 'Slow query detected' && ($event->context['source'] ?? '') === 'filter_apply') {
            $events[] = $event;
        }
    });

    $payload = [
        'screen' => 'admin.patients',
        'conditions' => ['search' => 'slow'],
        'queries' => [
            ['sql' => 'select * from patients', 'bindings' => [1], 'time_ms' => 0.1],
        ],
        'returned' => ['total' => 1, 'ids' => [1]],
    ];

    $logger = new FilterApplyDebugLogger;

    expect($logger->logIfSlow($payload))->toBeTrue()
        ->and($events)->toHaveCount(1)
        ->and($events[0]->level)->toBe('warning')
        ->and($events[0]->context['screen'])->toBe('admin.patients')
        ->and($events[0]->context['queries'][0]['bindings'])->toBe([1]);
});

it('logs filter apply failures with exception class and masked message only', function (): void {
    $events = [];

    Log::listen(static function ($event) use (&$events): void {
        if ($event->message === 'filter.apply.failed') {
            $events[] = $event;
        }
    });

    $logger = new FilterApplyDebugLogger;
    $logger->logError([
        'screen' => 'physio.patients',
        'conditions' => ['search' => '*'],
        'queries' => [],
        'returned' => [],
    ], new RuntimeException('Delivery failed for patient@example.com'));

    expect($events)->toHaveCount(1)
        ->and($events[0]->level)->toBe('error')
        ->and($events[0]->context['source'])->toBe('filter_apply')
        ->and($events[0]->context['exception_class'])->toBe(RuntimeException::class)
        ->and($events[0]->context['message'])->toBe('Delivery failed for p***@example.com')
        ->and($events[0]->context)->not->toHaveKey('trace');
});
