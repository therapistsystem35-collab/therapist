<?php

declare(strict_types=1);

use App\Core\Audit\Actions\ClearSystemErrorsAction;
use App\Core\Audit\Models\SystemError;
use App\Core\ExceptionHandling\SystemErrorReporter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

it('dedupes identical system error writes within the window', function (): void {
    Cache::flush();

    $before = SystemError::query()->count();
    $exception = new RuntimeException('dedupe-boom');

    SystemErrorReporter::report('dedupe.test', 'error', ['url' => 'https://example.test/dedupe'], $exception);
    SystemErrorReporter::report('dedupe.test-again', 'error', ['url' => 'https://example.test/dedupe'], $exception);

    expect(SystemError::query()->count())->toBe($before + 1);
});

it('prunes system errors older than retention days', function (): void {
    $old = SystemError::query()->create([
        'message_stack_trace' => '[old] stale',
        'url' => null,
        'user_id' => null,
    ]);
    SystemError::query()->whereKey($old->id)->update([
        'created_at' => now()->subDays(40),
        'updated_at' => now()->subDays(40),
    ]);

    SystemError::query()->create([
        'message_stack_trace' => '[new] fresh',
        'url' => null,
        'user_id' => null,
    ]);

    Artisan::call('theralink:prune-system-errors', ['--days' => 30]);

    expect(SystemError::query()->where('message_stack_trace', 'like', '[old]%')->exists())->toBeFalse()
        ->and(SystemError::query()->where('message_stack_trace', 'like', '[new]%')->exists())->toBeTrue();
});

it('clears all system errors via action', function (): void {
    SystemError::query()->create([
        'message_stack_trace' => '[clear] a',
        'url' => null,
        'user_id' => null,
    ]);

    $deleted = app(ClearSystemErrorsAction::class)->execute();

    expect($deleted)->toBeGreaterThan(0)
        ->and(SystemError::query()->count())->toBe(0);
});
