<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

it('registers the rum web-vitals route', function (): void {
    expect(Route::has('rum.web-vitals'))->toBeTrue();
});

it('accepts a valid web vitals beacon and returns 204', function (): void {
    Event::fake([MessageLogged::class]);

    $this->postJson('/rum/web-vitals', [
        'panel' => 'physio',
        'route' => 'filament.physio.pages.patients',
        'path' => '/physio-dashboard/patients',
        'name' => 'LCP',
        'value' => 1840.2,
        'rating' => 'good',
        'navType' => 'navigate',
        'connection' => '4g',
        'id' => 'lcp-1',
    ])->assertNoContent();

    Event::assertDispatched(MessageLogged::class, function (MessageLogged $event): bool {
        return $event->message === 'rum.web_vitals'
            && ($event->context['name'] ?? null) === 'LCP'
            && ($event->context['panel'] ?? null) === 'physio';
    });
});

it('still returns 204 for invalid payloads', function (): void {
    $this->postJson('/rum/web-vitals', [
        'name' => 'NOT_A_METRIC',
        'value' => 1,
    ])->assertNoContent();

    $this->postJson('/rum/web-vitals', [
        'name' => 'LCP',
        'value' => 'nope',
    ])->assertNoContent();
});

it('skips logging when rum is disabled', function (): void {
    config()->set('theralink.rum.enabled', false);
    Event::fake([MessageLogged::class]);

    $this->postJson('/rum/web-vitals', [
        'panel' => 'admin',
        'name' => 'CLS',
        'value' => 0.05,
    ])->assertNoContent();

    Event::assertNotDispatched(MessageLogged::class);
});
