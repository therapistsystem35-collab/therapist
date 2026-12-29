<?php

declare(strict_types=1);

use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| Recheck 2: with APP_DEBUG=false a failure on a booking endpoint answers a clean message, never a stack
| trace, a file path or the exception text.
*/

function expectCleanError(TestResponse $response): void
{
    $response->assertStatus(500);
    $body = $response->getContent();

    foreach (['boom-secret-text', 'Stack trace', '#0 ', '/vendor/', base_path(), 'RuntimeException', '.php'] as $leak) {
        expect($body)->not->toContain($leak);
    }
}

function failOnBookingRoutes(): void
{
    config()->set('app.debug', false);
    Event::listen(RouteMatched::class, function (RouteMatched $event): void {
        if (str_contains((string) $event->route->getName(), 'booking.')) {
            throw new RuntimeException('boom-secret-text '.base_path('app/X.php'));
        }
    });
}

it('the public booking page hides the exception when debug is off', function (): void {
    [, , $slug] = publicFlowSetUp();
    failOnBookingRoutes();

    expectCleanError($this->get("/book/{$slug}"));
    expectCleanError($this->postJson("/book/{$slug}/type", ['patient_type' => 'new']));
});

it('the manage link hides the exception when debug is off', function (): void {
    publicFlowSetUp();
    failOnBookingRoutes();

    expectCleanError($this->getJson('/booking/'.str_repeat('a', 43)));
    expectCleanError($this->get('/booking/'.str_repeat('a', 43)));
});
