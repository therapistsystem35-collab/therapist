<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Models\SystemError;
use App\Domains\CompanyExpenses\Database\Seeders\ExpenseCategorySeeder;
use App\Domains\Notifications\Models\Notification;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Admins;
use App\Filament\Admin\Pages\Analytics;
use App\Filament\Admin\Pages\Billing;
use App\Filament\Admin\Pages\CompanyExpenses;
use App\Filament\Admin\Pages\ContactSubmissions;
use App\Filament\Admin\Pages\ExerciseLibraryImport;
use App\Filament\Admin\Pages\Leads;
use App\Filament\Admin\Pages\Notifications;
use App\Filament\Admin\Pages\Seeds;
use App\Filament\Admin\Pages\Storage\StoragePage;
use App\Filament\Admin\Pages\SystemActivity;
use App\Filament\Admin\Pages\SystemErrors;
use App\Filament\Admin\Pages\SystemSettings;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\BrowserPath;
use Tests\Browser\Support\DomClick;

/**
 * Phase 8 — Admin ops (smoke). Skip live payment providers.
 */
test('admin billing table renders', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-billing@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::openDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Billing::getUrl(panel: 'admin')))
        ->assertSee('Billing');
})->group('e2e', 'e2e-phase-8');

test('admin settings page loads without triggering backup', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-settings@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::openDashboard($admin)
        ->navigate(BrowserPath::fromUrl(SystemSettings::getUrl(panel: 'admin')))
        ->assertSee('General Settings')
        ->assertSee('Notifications');
})->group('e2e', 'e2e-phase-8');

test('admin seeds page loads and opens confirm modal without running', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-seeds@example.com',
        'is_active' => true,
    ]);

    $page = AuthBrowser::openDashboard($admin);
    $page->navigate(BrowserPath::fromUrl(Seeds::getUrl(panel: 'admin')))
        ->assertSee('Seeds')
        ->assertSee('Seed subscription plans')
        ->assertSee('Seed ROM templates')
        ->assertSee('Seed admin accounts');

    DomClick::text($page, 'Seed subscription plans');
    $page->assertSee('Seed subscription plans?')
        ->assertSee('Free Trial, Starter, and Basic');
})->group('e2e', 'e2e-phase-8');

test('admin exercise library import page loads', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-library-import@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::openDashboard($admin)
        ->navigate(BrowserPath::fromUrl(ExerciseLibraryImport::getUrl(panel: 'admin')))
        ->assertSee('Exercise library import')
        ->assertSee('Import all')
        ->assertSee('Attach missing images');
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

    $page = AuthBrowser::openDashboard($admin);
    $page->navigate(BrowserPath::fromUrl(Notifications::getUrl(panel: 'admin')))
        ->assertSee('E2e Storage Warning');

    DomClick::selector($page, '[aria-label="Unread notification: E2e Storage Warning"]');
    $page->assertSee('Clinic storage is approaching the plan limit.');
})->group('e2e', 'e2e-phase-8');

test('admin system activity opens details modal', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-activity@example.com',
        'first_name' => 'E2e',
        'middle_name' => null,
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

    $page = AuthBrowser::openDashboard($admin);
    $page->navigate(BrowserPath::fromUrl(SystemActivity::getUrl(panel: 'admin')))
        ->assertSee('System activity');

    DomClick::text($page, 'View details');
    $page->assertSee('E2e Ops exported admin analytics as csv.')
        ->assertSee('Analytics Exported')
        ->assertSee('Developer details');
})->group('e2e', 'e2e-phase-8');

test('admin contact inbox renders', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-contact@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::openDashboard($admin)
        ->navigate(BrowserPath::fromUrl(ContactSubmissions::getUrl(panel: 'admin')))
        ->assertSee('Contact submissions');
})->group('e2e', 'e2e-phase-8');

test('admin admins management table renders and lists accounts', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-super@example.com',
        'first_name' => 'Super',
        'middle_name' => null,
        'last_name' => 'Administrator',
        'is_active' => true,
    ]);

    AuthBrowser::openDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Admins::getUrl(panel: 'admin')))
        ->assertSee('Admins')
        ->assertSee('Super Administrator')
        ->assertSee('Create admin');
})->group('e2e', 'e2e-phase-8');

test('admin analytics page renders with period filter pills', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-analytics@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::openDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Analytics::getUrl(panel: 'admin')))
        ->assertSee('Analytics')
        ->assertSee('Platform growth')
        ->assertSee('7 days')
        ->assertSee('30 days')
        ->assertSee('90 days')
        ->assertSee('12 months');
})->group('e2e', 'e2e-phase-8');

test('admin storage overview page renders metrics and therapists table', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-storage@example.com',
        'is_active' => true,
    ]);
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Storage',
        'last_name' => 'Practitioner',
        'email' => 'storage-practitioner@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    AuthBrowser::openDashboard($admin)
        ->navigate(BrowserPath::fromUrl(StoragePage::getUrl(panel: 'admin')))
        ->assertSee('Storage')
        ->assertSee('TOTAL USED')
        ->assertSee('Storage Practitioner');
})->group('e2e', 'e2e-phase-8');

test('admin system errors viewer renders and displays error modal', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-errors@example.com',
        'is_active' => true,
    ]);

    SystemError::query()->create([
        'user_id' => $admin->id,
        'url' => 'https://theralink.cloud/api/v1/test-failure',
        'message_stack_trace' => "RuntimeError: Simulated system error for E2E verification\n  at /var/www/html/app/Test.php:42",
    ]);

    $page = AuthBrowser::openDashboard($admin);
    $page->navigate(BrowserPath::fromUrl(SystemErrors::getUrl(panel: 'admin')))
        ->assertSee('System Errors')
        ->assertSee('https://theralink.cloud/api/v1/test-failure');

    DomClick::text($page, 'View');
    $page->assertSee('Simulated system error for E2E verification');
})->group('e2e', 'e2e-phase-8');

test('admin leads list renders and opens create modal', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-leads@example.com',
        'is_active' => true,
    ]);

    $phone = '+96171990888';
    TherapistLead::query()->create([
        'name' => 'E2e Lead Prospect',
        'phone' => $phone,
        'phone_digits' => '96171990888',
        'status' => TherapistLeadStatus::NotContacted,
        'source' => null,
        'notes' => null,
        'follow_up_date' => null,
        'last_contacted_at' => null,
    ]);

    $page = AuthBrowser::openDashboard($admin);
    $page->navigate(BrowserPath::fromUrl(Leads::getUrl(panel: 'admin')))
        ->assertSee('Leads')
        ->assertSee('E2e Lead Prospect')
        ->assertSee('Track therapists to follow up about subscribing.');

    DomClick::selector($page, 'button.pcd-btn--primary.pcd-btn--section-edit');
    $page->assertSee('Track a therapist you have spoken to or have a phone number for.');
})->group('e2e', 'e2e-phase-8');

test('admin company expenses page renders categories shell', function (): void {
    (new ExpenseCategorySeeder)->run();

    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-expenses@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::openDashboard($admin)
        ->navigate(BrowserPath::fromUrl(CompanyExpenses::getUrl(panel: 'admin')))
        ->assertSee('Company Expenses')
        ->assertSee('Company expenses');
})->group('e2e', 'e2e-phase-8');
