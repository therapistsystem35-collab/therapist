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
        ->toContain('admin-dashboard.css')
        ->toContain('subscription-plans-page')
        ->toContain('loading.css')
        ->toContain('scrollbar.css')
        ->toContain('id="tl-css-gate"')
        ->toContain('tl-page-loader')
        ->toContain('admin-laralcn-shell__body')
        ->toContain('tl-brand-mark-wipe')
        ->toContain('Images/Logo-dashboards.svg')
        ->toContain('tl-brand-mark')
        ->toContain('--tl-brand-mark-src')
        ->toContain('loading-actions.js')
        ->toContain('data-tl-css-defer')
        ->toContain('wire:navigate')
        ->not->toContain('tl-nav-progress')
        // Panels inline page-loader via css-gate-critical; no second linked copy.
        ->not->toMatch('/<link[^>]+page-loader\.css/');
});

it('renders admin dashboard page content without legacy page shell wrappers', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard')
        ->assertOk()
        ->assertDontSee('admin-page-shell', false)
        ->assertSee('admin-dashboard__stat', false);
});
