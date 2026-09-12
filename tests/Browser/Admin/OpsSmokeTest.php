<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Billing;
use App\Filament\Admin\Pages\ContactSubmissions;
use App\Filament\Admin\Pages\Notifications;
use App\Filament\Admin\Pages\SystemActivity;
use App\Filament\Admin\Pages\SystemSettings;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\BrowserPath;

/**
 * Phase 8 — Admin ops (smoke). Skip LogBull and live payment providers.
 */

test('admin billing table renders', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-billing@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Billing::getUrl(panel: 'admin')))
        ->assertSee('Billing');
})->group('e2e', 'e2e-phase-8');

test('admin settings page loads without triggering backup', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-settings@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(SystemSettings::getUrl(panel: 'admin')))
        ->assertSee('General Settings')
        ->assertSee('Notifications');
})->group('e2e', 'e2e-phase-8');

test('admin notifications list opens detail modal', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-notif@example.com',
        'is_active' => true,
    ]);
    $sender = User::factory()->admin()->create();

    Notification::query()->create([
        'from_user_id' => $sender->id,
        'to_user_id' => $admin->id,
        'user_id' => $admin->id,
        'title' => 'E2e Storage Warning',
        'message' => 'Clinic storage is approaching the plan limit.',
        'body' => 'Clinic storage is approaching the plan limit.',
        'type' => 'patient_created',
        'status' => 'unread',
        'read_at' => null,
        'severity' => 'info',
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Notifications::getUrl(panel: 'admin')))
        ->assertSee('E2e Storage Warning')
        ->click('[aria-label="Unread notification: E2e Storage Warning"]')
        ->assertSee('Clinic storage is approaching the plan limit.');
})->group('e2e', 'e2e-phase-8');

test('admin system activity opens details modal', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-activity@example.com',
        'first_name' => 'E2e',
        'last_name' => 'Ops',
        'is_active' => true,
    ]);

    AuditLog::query()->create([
        'user_id' => $admin->id,
        'action' => 'admin.analytics_exported',
        'entity_type' => 'admin_analytics',
        'entity_id' => 7,
        'old_values' => null,
        'new_values' => ['format' => 'csv'],
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(SystemActivity::getUrl(panel: 'admin')))
        ->assertSee('System activity')
        ->click('View details')
        ->assertSee('admin.analytics_exported');
})->group('e2e', 'e2e-phase-8');

test('admin contact inbox renders', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-contact@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(ContactSubmissions::getUrl(panel: 'admin')))
        ->assertSee('Contact submissions');
})->group('e2e', 'e2e-phase-8');
