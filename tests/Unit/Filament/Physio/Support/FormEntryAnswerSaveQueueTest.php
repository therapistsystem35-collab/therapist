<?php

declare(strict_types=1);

use App\Filament\Physio\Patients\Support\FormEntryAnswerSaveQueue;

it('chains a pending save that arrives while the first save is in flight', function (): void {
    $queue = new FormEntryAnswerSaveQueue;
    $saved = [];

    $queue->persist(1, 'first', function (string $value) use (&$saved, $queue): void {
        $saved[] = $value;

        if ($value === 'first') {
            $queue->persist(1, 'second', function (string $value) use (&$saved): void {
                $saved[] = $value;
            });
        }
    });

    expect($saved)->toBe(['first', 'second']);
});

it('persists only the last queued value when multiple edits stack during in-flight work', function (): void {
    $queue = new FormEntryAnswerSaveQueue;
    $saved = [];

    $queue->persist(5, 'alpha', function (string $value) use (&$saved, $queue): void {
        $saved[] = $value;

        if ($value === 'alpha') {
            $queue->persist(5, 'beta', fn (string $next) => $saved[] = $next);
            $queue->persist(5, 'gamma', fn (string $next) => $saved[] = $next);
        }
    });

    expect($saved)->toBe(['alpha', 'gamma']);
});
