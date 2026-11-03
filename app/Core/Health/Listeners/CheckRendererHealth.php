<?php

declare(strict_types=1);

namespace App\Core\Health\Listeners;

use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Core\Render\Interface\IRenderer;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Cache;

/**
 * Reports a degraded renderer to system_errors without failing /up: the app keeps
 * serving (pages render on the client, mail/PDF jobs retry), so a renderer outage
 * must not mark the app container unhealthy. Skipped where the renderer is not
 * configured (RENDERER_TOKEN empty).
 */
final class CheckRendererHealth
{
    private const string REPORTED_KEY = 'renderer:health:reported';

    public function __construct(
        private readonly IRenderer $renderer,
    ) {}

    public function handle(DiagnosingHealth $event): void
    {
        if ((string) config('renderer.token') === '' && ! config('renderer.fake')) {
            return;
        }

        $health = $this->renderer->health();

        if ($health->reachable && $health->browser === 'up') {
            return;
        }

        if (! Cache::add(self::REPORTED_KEY, true, (int) config('renderer.health_report_every_seconds', 300))) {
            return;
        }

        $problem = $health->reachable
            ? 'the renderer is up but its PDF browser is down'
            : 'the renderer is unreachable'.($health->error !== null ? " ({$health->error})" : '');

        report(new RendererUnavailableException("Health check: {$problem}."));
    }
}
