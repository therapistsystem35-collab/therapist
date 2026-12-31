<?php

declare(strict_types=1);

use App\Core\Audit\Models\SystemError;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;

beforeEach(fn () => Cache::flush());

/** The scheduled task registered under this name in routes/console.php. */
function scheduledEventNamed(string $name): Event
{
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => $event->description === $name);
    expect($event)->not->toBeNull();

    return $event;
}

it('reports a scheduled task that exits non-zero without throwing', function (): void {
    $event = scheduledEventNamed('whatsapp-check-quality');
    $event->exitCode = 1;

    $event->callAfterCallbacks(app());

    $row = SystemError::query()->sole();
    expect($row->message_stack_trace)
        ->toStartWith('[Scheduled task failed: whatsapp-check-quality]')
        ->toContain('"task": "whatsapp-check-quality"')
        ->toContain('"exit_code": 1');
});

it('reports nothing when a scheduled task succeeds', function (): void {
    $event = scheduledEventNamed('whatsapp-check-quality');
    $event->exitCode = 0;

    $event->callAfterCallbacks(app());

    expect(SystemError::query()->count())->toBe(0);
});

it('hooks every scheduled task, one row each when they fail together', function (): void {
    $events = app(Schedule::class)->events();
    expect($events)->not->toBeEmpty();

    foreach ($events as $event) {
        $event->exitCode = 1;
        $event->callAfterCallbacks(app());
    }

    expect(SystemError::query()->count())->toBe(count($events));
});
