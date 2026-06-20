<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;

it('injects shared loading assets on admin panel pages', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/subscription-plans');

    $response->assertOk();
    $html = $response->getContent();

    expect($html)
        ->toContain('admin-panel.css')
        ->toContain('loading.css')
        ->toContain('id="tl-nav-progress"')
        ->toContain('loading-actions.js')
        ->toContain('wire:navigate');
});
