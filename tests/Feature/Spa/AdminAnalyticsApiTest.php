<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

it('requires authentication for admin analytics', function (): void {
    $this->getJson('/api/admin/analytics/options')->assertUnauthorized();
});

it('returns admin analytics options and a section payload', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->getJson('/api/admin/analytics/options')
        ->assertOk()
        ->assertJsonStructure([
            'data' => ['plans', 'therapists'],
            'meta' => ['sections', 'presets'],
        ]);

    $section = AdminAnalyticsService::SECTIONS[0];

    $this->actingAs($admin)
        ->getJson("/api/admin/analytics/sections/{$section}?period=30_days")
        ->assertOk()
        ->assertJsonPath('meta.section', $section);
});

it('queues an admin analytics csv export', function (): void {
    Queue::fake();
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->postJson('/api/admin/exports', [
            'type' => 'analytics_csv',
            'period' => '30_days',
        ])
        ->assertAccepted()
        ->assertJsonPath('status', 'queued');

    expect(AdminExportRequest::query()->where('requested_by', $admin->id)->exists())->toBeTrue();
});
