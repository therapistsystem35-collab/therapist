<?php

declare(strict_types=1);

use App\Core\AgenticAi\Jobs\GenerateCaseAgentBriefJob;
use App\Domains\Booking\Jobs\ExpireBookingRequestsJob;
use App\Domains\Booking\Jobs\PurgeBookingRequestDataJob;
use App\Domains\Exercises\Jobs\BackfillExerciseLibraryImagesChunkJob;
use App\Domains\Exercises\Jobs\ImportExerciseLibraryChunkJob;
use App\Domains\Exercises\Jobs\WipeExercisesChunkJob;
use App\Domains\Notifications\Jobs\BroadcastNotificationsJob;
use App\Domains\Patients\Jobs\SendMonthlyNeglectedCasesReportJob;

/**
 * The jobs whose $timeout is above the 'redis' connection's retry_after: on it, a second worker took them back
 * while they were still running. They go to the 'long' connection (config/queue.php).
 *
 * @return array<string, object>
 */
function longQueueJobs(): array
{
    return [
        'case brief' => new GenerateCaseAgentBriefJob(1, 2, 3, 4),
        'expire booking requests' => new ExpireBookingRequestsJob,
        'purge booking data' => new PurgeBookingRequestDataJob,
        'import chunk' => new ImportExerciseLibraryChunkJob([1], 1),
        'wipe chunk' => new WipeExercisesChunkJob([1], 1),
        'backfill chunk' => new BackfillExerciseLibraryImagesChunkJob([], 1),
        'notification fan out' => new BroadcastNotificationsJob(1, 'Title', 'Body', [2]),
        'monthly report' => new SendMonthlyNeglectedCasesReportJob(1, '2026-12-01'),
    ];
}

it('puts every long job on the long connection', function (): void {
    foreach (longQueueJobs() as $name => $job) {
        expect($job->connection)->toBe('long', $name);
    }
});

it('keeps the long connection reservation above every long job timeout', function (): void {
    $retryAfter = (int) config('queue.connections.long.retry_after');

    foreach (longQueueJobs() as $name => $job) {
        expect($retryAfter)->toBeGreaterThan((int) $job->timeout, $name);
    }
});

it('keeps the long jobs off the redis connection only because they need it', function (): void {
    $redisRetryAfter = (int) config('queue.connections.redis.retry_after');

    foreach (longQueueJobs() as $name => $job) {
        expect((int) $job->timeout)->toBeGreaterThanOrEqual($redisRetryAfter, $name);
    }
});

it('gives the long worker its own queue name', function (): void {
    expect(config('queue.connections.long.queue'))->toBe('long')
        ->and(file_get_contents(base_path('docker/queue-workers.sh')))
        ->toContain('queue:work long --queue=long');
});

it('puts the exercise library chunks on long-bulk and every other long job on long', function (): void {
    $bulk = ['import chunk', 'wipe chunk', 'backfill chunk'];

    foreach (longQueueJobs() as $name => $job) {
        expect($job->queue)->toBe(in_array($name, $bulk, true) ? 'long-bulk' : null, $name);
    }
});

it('gives the long-bulk queue a worker of its own on the long connection', function (): void {
    $script = (string) file_get_contents(base_path('docker/queue-workers.sh'));

    expect($script)->toContain('queue:work long --queue=long-bulk ')
        ->and($script)->toContain('"$long_bulk_pid"');
});
