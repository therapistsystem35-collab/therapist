<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\AuthBrowser;

/**
 * Phase 1 — Auth and panel routing.
 */

test('admin login lands on admin dashboard shell', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'e2e-admin@example.com',
        'is_active' => true,
    ]);

    AuthBrowser::loginToDashboard($admin)
        ->assertSee('Total therapists')
        ->assertSee('Key metrics');
})->group('e2e', 'e2e-phase-1');

test('physio login lands on physio dashboard shell', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio@example.com',
        'last_name' => 'Smith',
        'is_active' => true,
    ]);

    TherapistProfile::factory()
        ->physicalTherapist()
        ->for($therapist)
        ->create();

    AuthBrowser::loginToDashboard($therapist)
        ->assertSee('Welcome back, Dr. Smith')
        ->assertSee('Ready to help your patients today?');
})->group('e2e', 'e2e-phase-1');

test('patient login lands on patient dashboard shell', function (): void {
    $patient = User::factory()->patient()->create([
        'phone' => '+96171999888',
        'email' => null,
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);

    AuthBrowser::loginToDashboard($patient)
        ->assertSee('Your treatment')
        ->assertSee('No reports yet')
        ->assertSee('Sign out');
})->group('e2e', 'e2e-phase-1');

test('physio hitting admin panel is bounced to physio dashboard', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-cross@example.com',
        'last_name' => 'Jones',
        'is_active' => true,
    ]);

    TherapistProfile::factory()
        ->physicalTherapist()
        ->for($therapist)
        ->create();

    AuthBrowser::loginToDashboard($therapist)
        ->navigate('/admin-dashboard')
        ->assertPathIs('/physio-dashboard')
        ->assertSee('Ready to help your patients today?')
        ->assertDontSee('Total therapists');
})->group('e2e', 'e2e-phase-1');

test('patient hitting physio panel is bounced to patient dashboard', function (): void {
    $patient = User::factory()->patient()->create([
        'phone' => '+96171888777',
        'email' => null,
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);

    AuthBrowser::loginToDashboard($patient)
        ->navigate('/physio-dashboard')
        ->assertPathIs('/patient-dashboard')
        ->assertSee('Your treatment');
})->group('e2e', 'e2e-phase-1');

test('invalid credentials show login card error', function (): void {
    User::factory()->therapist()->create([
        'email' => 'e2e-badlogin@example.com',
        'is_active' => true,
    ]);

    $page = visit('/login');

    $page->assertPresent('#email');
    AuthBrowser::prepareLoginForm($page);

    $page->fill('#email', 'e2e-badlogin@example.com')
        ->fill('#password', 'wrong-password')
        ->click('#loginBtn')
        ->assertPathIs('/login')
        ->assertSee('These credentials do not match our records.');
})->group('e2e', 'e2e-phase-1');

test('forgot password page renders', function (): void {
    visit('/forgot-password')
        ->assertSee('Forgot Password')
        ->assertSee('Enter your phone number or email address')
        ->assertSee('Send Code');
})->group('e2e', 'e2e-phase-1');
