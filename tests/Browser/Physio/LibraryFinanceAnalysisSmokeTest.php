<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\Patient;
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
use Carbon\Carbon;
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
    (new TransactionCategorySeeder)->run();
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-income@example.com');

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(IncomeStatement::getUrl(panel: 'physio')))
        ->assertSee('Income Statement')
        ->assertDontSee('Whish');
})->group('e2e', 'e2e-phase-6');

test('physio creates an income row from quick entry', function (): void {
    (new TransactionCategorySeeder)->run();
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-income-create@example.com');
    $sessionFees = \App\Domains\Finance\Models\TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();
    $desc = 'E2e Quick Income '.random_int(1000, 9999);
    $today = now()->format('Y-m-d');

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(IncomeStatement::getUrl(panel: 'physio')))
        ->resize(1280, 900)
        ->assertSee('Quick Entry')
        ->select('#is-create-type', 'income')
        ->select('#is-create-cat', (string) $sessionFees->id)
        ->fill('#is-create-desc', $desc)
        ->fill('#is-create-amount', '55')
        ->fill('#is-create-date', $today)
        ->click('.is-entry-card__form button[type="submit"]')
        ->assertSee($desc);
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

test('physio analysis inactive patients shows flagged list chrome', function (): void {
    Carbon::setTestNow('2026-06-16');

    $therapist = e2ePhysioLibraryTherapist('e2e-physio-inactive@example.com');
    assignTherapistBasicAutomationPlan($therapist);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'E2eInactive',
        'middle_name' => null,
        'last_name' => 'Patient',
        'phone' => '+96171990801',
        'email' => null,
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'created_at' => Carbon::today()->subDays(50),
    ]);
    Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->id,
        'status' => 'active',
        'injury_date' => Carbon::today()->subDays(60)->toDateString(),
    ]);
    AppointmentSchedule::create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => Carbon::today()->subDays(45)->toDateString(),
        'time' => '10:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => AppointmentStatus::Completed->value,
    ]);

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(Analysis::getUrl(panel: 'physio')))
        ->resize(1280, 900)
        ->assertSee('Inactive patients')
        ->assertSee('1 flagged')
        ->assertSee('E2eInactive Patient')
        ->assertSee('open')
        ->assertDontSee('No inactive patients with open cases');

    Carbon::setTestNow();
})->group('e2e', 'e2e-phase-6');

test('physio analysis inactive patients empty state when none flagged', function (): void {
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-inactive-empty@example.com');
    assignTherapistBasicAutomationPlan($therapist);

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(Analysis::getUrl(panel: 'physio')))
        ->resize(1280, 900)
        ->assertSee('Inactive patients')
        ->assertSee('No inactive patients with open cases')
        ->assertDontSee('flagged');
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

test('physio saves profile details from settings', function (): void {
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-settings-save@example.com');
    $newLast = 'Saved'.random_int(100, 999);

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(Settings::getUrl(panel: 'physio')))
        ->resize(1280, 900)
        ->assertPresent('#profile-last-name')
        ->fill('#profile-last-name', $newLast)
        ->click('button:has-text("Save changes")')
        ->assertSee('Profile saved successfully');

    expect($therapist->fresh()->last_name)->toBe($newLast);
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

test('physio marks all notifications as read from inbox', function (): void {
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-notifs-read@example.com');
    $admin = User::factory()->admin()->create();

    Notification::query()->create([
        'from_user_id' => $admin->id,
        'to_user_id' => $therapist->id,
        'user_id' => $therapist->id,
        'title' => 'E2e Mark All Read',
        'message' => 'Mark-all smoke.',
        'body' => 'Mark-all smoke.',
        'type' => 'physio_session_completed',
        'status' => 'unread',
        'severity' => 'success',
    ]);

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(Notifications::getUrl(panel: 'physio')))
        ->resize(1280, 900)
        ->assertSee('E2e Mark All Read')
        ->click('[data-notifications-mark-all-read]')
        ->assertSee('Mark all as read?')
        ->click('#notif-mark-all-read button:has-text("Mark all as read"), button.tm-btn--primary:has-text("Mark all as read")')
        ->assertDontSee('Mark all as read?');

    expect(
        Notification::query()
            ->where('to_user_id', $therapist->id)
            ->where('status', 'unread')
            ->exists()
    )->toBeFalse();
})->group('e2e', 'e2e-phase-6');

test('physio template builder page renders create form', function (): void {
    $therapist = e2ePhysioLibraryTherapist('e2e-physio-tpl-builder@example.com');

    $page = AuthBrowser::loginToDashboard($therapist);
    $page->navigate(BrowserPath::fromUrl(EditTemplate::getUrl(panel: 'physio')))
        ->assertSee('Template details')
        ->assertPresent('#template-name')
        ->assertSee('Applies to');
})->group('e2e', 'e2e-phase-6');
