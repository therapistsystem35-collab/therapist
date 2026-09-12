<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use App\Filament\Physio\Pages\ExerciseDetails;
use App\Filament\Physio\Pages\Exercises;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use App\Filament\Physio\Pages\Notifications;
use App\Filament\Physio\Pages\Settings;
use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Templates\EditTemplate;
use App\Filament\Physio\Templates\TemplateDetails;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\BrowserPath;

/**
 * Phase 6 — Physio exercises, templates, finance, analysis (smoke).
 */

function e2ePhysioLibraryTherapist(string $email): User
{
    $user = User::factory()->therapist()->create([
        'email' => $email,
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'currency' => 'USD',
    ]);

    return $user;
}

test('physio exercises list opens exercise details', function (): void {
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-ex@example.com');

    $exercise = Exercise::query()->create([
        'name' => 'E2e Band Pull',
        'desc' => 'Smoke detail',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'shoulder',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    $page = AuthBrowser::loginToDashboard($therapist);
    $page->navigate(BrowserPath::fromUrl(Exercises::getUrl(panel: 'physio')))
        ->assertSee('E2e Band Pull')
        ->navigate(BrowserPath::fromUrl(ExerciseDetails::getUrl([
            'exercise' => (int) $exercise->id,
        ], panel: 'physio')))
        ->assertSee('E2e Band Pull')
        ->assertSee('Exercise overview');
})->group('e2e', 'e2e-phase-6');

test('physio templates list opens template details', function (): void {
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-tpl@example.com');

    $template = Template::query()->create([
        'user_id' => $therapist->id,
        'name' => 'E2e Knee Intake',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    $page = AuthBrowser::loginToDashboard($therapist);
    $page->navigate(BrowserPath::fromUrl(TemplatesList::getUrl(panel: 'physio')))
        ->assertSee('E2e Knee Intake')
        ->navigate(BrowserPath::fromUrl(TemplateDetails::getUrl([
            'template_id' => EncryptedId::encode((int) $template->id),
        ], panel: 'physio')))
        ->assertSee('E2e Knee Intake')
        ->assertSee('Times used');
})->group('e2e', 'e2e-phase-6');

test('physio income statement renders without Whish checkout', function (): void {
    (new TransactionCategorySeeder())->run();
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-income@example.com');

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(IncomeStatement::getUrl(panel: 'physio')))
        ->assertSee('Income Statement')
        ->assertDontSee('Whish');
})->group('e2e', 'e2e-phase-6');

test('physio analysis period pills switch weekly monthly yearly', function (): void {
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-analysis@example.com');

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(Analysis::getUrl(panel: 'physio')))
        ->assertSee('Weekly')
        ->assertSee('Monthly')
        ->assertSee('Yearly')
        ->click('Monthly')
        ->assertSee('Monthly')
        ->click('Yearly')
        ->assertSee('Yearly');
})->group('e2e', 'e2e-phase-6');

test('physio settings page renders with tabs and profile details', function (): void {
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-settings@example.com');

    $page = AuthBrowser::loginToDashboard($therapist);
    $page->navigate(BrowserPath::fromUrl(Settings::getUrl(panel: 'physio')))
        ->assertSee('Profile')
        ->assertSee('Appointment')
        ->assertSee('Security')
        ->assertPresent('#profile-first-name')
        ->assertPresent('#profile-last-name');
})->group('e2e', 'e2e-phase-6');

test('physio notifications list opens detail modal', function (): void {
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-notifs@example.com');
    $admin = User::factory()->admin()->create();

    Notification::query()->create([
        'from_user_id' => $admin->id,
        'to_user_id' => $therapist->id,
        'user_id' => $therapist->id,
        'title' => 'E2e Physio Notification',
        'message' => 'Details for the physio smoke test.',
        'body' => 'Details for the physio smoke test.',
        'type' => 'physio_session_completed',
        'status' => 'unread',
        'severity' => 'success',
    ]);

    $page = AuthBrowser::loginToDashboard($therapist);
    $page->navigate(BrowserPath::fromUrl(Notifications::getUrl(panel: 'physio')))
        ->assertSee('E2e Physio Notification')
        ->click('.notif-item')
        ->assertPresent('.notif-detail-overlay.is-open')
        ->click('.notif-detail-modal button:has-text("Close")')
        ->assertNotPresent('.notif-detail-overlay.is-open');
})->group('e2e', 'e2e-phase-6');

test('physio template builder page renders create form', function (): void {
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-tpl-builder@example.com');

    $page = AuthBrowser::loginToDashboard($therapist);
    $page->navigate(BrowserPath::fromUrl(EditTemplate::getUrl(panel: 'physio')))
        ->assertSee('Template details')
        ->assertPresent('#template-name')
        ->assertSee('Applies to');
})->group('e2e', 'e2e-phase-6');

