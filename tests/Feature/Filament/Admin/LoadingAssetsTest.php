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
        ->toContain('page-loader.css')
        ->toContain('scrollbar.css')
        ->toContain('id="tl-css-gate"')
        ->toContain('tl-page-loader')
        ->toContain('Images/icon.svg')
        ->toContain('tl-brand-mark')
        ->toContain('loading-actions.js')
        ->toContain('wire:navigate')
        ->not->toContain('tl-nav-progress');
});

it('renders admin dashboard page content without legacy page shell wrappers', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard')
        ->assertOk()
        ->assertDontSee('admin-page-shell', false)
        ->assertSee('admin-dashboard__stat', false);
});
