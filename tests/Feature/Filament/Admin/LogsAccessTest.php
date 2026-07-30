<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use App\Filament\Admin\Navigation\LogsAccess;

it('registers the Logs sidebar link directly to LogBull in a new tab', function (): void {
    config([
        'logging.channels.logbull.project_id' => 'test-project-id',
        'logging.channels.logbull.ui_url' => 'https://logs.example.test',
    ]);

    [$item] = LogsAccess::getNavigationItems();

    expect($item->getUrl())->toBe('https://logs.example.test/')
        ->and($item->shouldOpenUrlInNewTab())->toBeTrue();
});

it('does not register the old internal logs launcher route', function (): void {
    $admin = User::factory()->admin()->create();

    config([
        'logging.channels.logbull.project_id' => 'test-project-id',
        'logging.channels.logbull.ui_url' => 'https://logs.example.test',
    ]);

    $this->actingAs($admin)
        ->get('/admin-dashboard/logs')
        ->assertNotFound();
});

it('renders the admin sidebar Logs link directly to LogBull with target blank', function (): void {
    $admin = User::factory()->admin()->create();

    config([
        'logging.channels.logbull.project_id' => 'test-project-id',
        'logging.channels.logbull.ui_url' => 'https://logs.example.test',
    ]);

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect(preg_match(
        '/<a\b(?=[^>]*data-sidebar="menu-button")(?=[^>]*href="https:\/\/logs\.example\.test\/")(?=[^>]*target="_blank")(?=[^>]*rel="noopener noreferrer")[^>]*>/',
        $html,
    ))->toBe(1);
});

it('renders the dashboard quick link directly to LogBull with target blank', function (): void {
    $admin = User::factory()->admin()->create();

    config([
        'logging.channels.logbull.project_id' => 'test-project-id',
        'logging.channels.logbull.ui_url' => 'https://logs.example.test',
    ]);

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect(preg_match(
        '/<a\b(?=[^>]*class="[^"]*admin-dashboard__quick-link)(?=[^>]*href="https:\/\/logs\.example\.test\/")(?=[^>]*target="_blank")(?=[^>]*rel="noopener noreferrer")[^>]*>/',
        $html,
    ))->toBe(1)
        ->and($html)->toContain('Check logs');
});

it('uses the fallback LogBull ui url when LOGBULL_UI_URL is unset', function (): void {
    config([
        'logging.channels.logbull.project_id' => 'test-project-id',
        'logging.channels.logbull.ui_url' => null,
    ]);

    expect(LogsAccess::getLogBullUiUrl())->toBe('http://127.0.0.1:4005/');
});
