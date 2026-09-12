<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Admin\Pages\ExerciseDetails;
use App\Filament\Admin\Pages\Exercises;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Admin\Pages\Patients;
use App\Filament\Admin\Pages\PlanDetails;
use App\Filament\Admin\Pages\SubscriptionPlans;
use App\Filament\Admin\Pages\Templates;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use App\Filament\Admin\Pages\Therapist\Therapists;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\BrowserPath;

/**
 * Phase 7 — Admin people and library (smoke). Therapist hard-delete: blocked path only.
 */

test('admin dashboard shows key metrics shell', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-dash@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Dashboard::getUrl(panel: 'admin')))
        ->assertSee('Total therapists')
        ->assertSee('Key metrics');
})->group('e2e', 'e2e-phase-7');

test('admin therapists list opens therapist details', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-th@example.com',
        'is_active' => true,
    ]);
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'E2eAdmin',
        'last_name' => 'Therapist',
        'email' => 'e2e-listed-physio@example.com',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Therapists::getUrl(panel: 'admin')))
        ->assertSee('E2eAdmin Therapist')
        ->navigate(BrowserPath::fromUrl(TherapistDetails::getUrl([
            'therapist_id' => encrypt((int) $profile->id),
        ], panel: 'admin')))
        ->assertSee('E2eAdmin Therapist');
})->group('e2e', 'e2e-phase-7');

test('admin therapist hard-delete blocked path shows guard message', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-del@example.com',
        'is_active' => true,
    ]);
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'E2eBlocked',
        'last_name' => 'Delete',
        'email' => 'e2e-blocked-delete@example.com',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);
    $patientUser = User::factory()->patient()->create();
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => (int) $therapist->id,
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Therapists::getUrl(panel: 'admin')))
        ->assertSee('E2eBlocked Delete')
        ->click('tr:has-text("E2eBlocked Delete") [aria-label="Delete"]')
        ->assertSee('Delete therapist')
        ->click('button.tm-btn--danger')
        ->assertSee('Cannot delete therapist');
})->group('e2e', 'e2e-phase-7');

test('admin patients list opens patient detail', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-pat@example.com',
        'is_active' => true,
    ]);
    $patientUser = User::factory()->patient()->create([
        'first_name' => 'E2eAdmin',
        'last_name' => 'Patient',
    ]);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Patients::getUrl(panel: 'admin')))
        ->assertSee('E2eAdmin Patient')
        ->navigate(BrowserPath::fromUrl(PatientDetail::getUrl([
            'patient' => EncryptedId::encode((int) $patient->id),
        ], panel: 'admin')))
        ->assertSee('E2eAdmin Patient');
})->group('e2e', 'e2e-phase-7');

test('admin exercises list opens exercise details', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-ex@example.com',
        'is_active' => true,
    ]);
    $exercise = Exercise::query()->create([
        'name' => 'E2e Admin Squat',
        'desc' => 'd',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Exercises::getUrl(panel: 'admin')))
        ->assertSee('E2e Admin Squat')
        ->navigate(BrowserPath::fromUrl(ExerciseDetails::getUrl([
            'exercise_id' => (int) $exercise->id,
        ], panel: 'admin')))
        ->assertSee('E2e Admin Squat');
})->group('e2e', 'e2e-phase-7');

test('admin templates list shows seeded template', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-tpl@example.com',
        'is_active' => true,
    ]);
    Template::query()->create([
        'user_id' => null,
        'name' => 'E2e Admin Template',
        'desc' => null,
        'type' => 'system',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
        'is_active' => true,
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(Templates::getUrl(panel: 'admin')))
        ->assertSee('E2e Admin Template');
})->group('e2e', 'e2e-phase-7');

test('admin subscription plans list opens plan details', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin-plans@example.com',
        'is_active' => true,
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'E2e Starter Plan',
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->navigate(BrowserPath::fromUrl(SubscriptionPlans::getUrl(panel: 'admin')))
        ->assertSee('E2e Starter Plan')
        ->navigate(BrowserPath::fromUrl(PlanDetails::getUrl([
            'plan_id' => (int) $plan->id,
        ], panel: 'admin')))
        ->assertSee('E2e Starter Plan');
})->group('e2e', 'e2e-phase-7');
