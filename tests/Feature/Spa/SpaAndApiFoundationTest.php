<?php

declare(strict_types=1);

it('serves the react spa shell under /app', function (): void {
    $this->get('/app')
        ->assertOk()
        ->assertSee('id="react-root"', false);
});

it('serves nested spa paths for the client router', function (): void {
    $this->get('/app/patients')
        ->assertOk()
        ->assertSee('id="react-root"', false);
});

it('exposes the api health endpoint under /api', function (): void {
    $this->getJson('/api/health')
        ->assertOk()
        ->assertExactJson([
            'ok' => true,
            'service' => 'theralink-api',
        ]);
});
