<?php

declare(strict_types=1);

use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\DomClick;

/**
 * Phase 0 smoke: login page renders in a real browser.
 */
test('login page shows email and password fields', function (): void {
    $page = visit('/login');

    $page->assertSee('Email or Phone Number')
        ->assertSee('Password')
        ->assertPresent('#email')
        ->assertPresent('#password')
        ->assertPresent('#loginBtn');
})->group('e2e', 'e2e-phase-0');

test('login page renders at mobile viewport', function (): void {
    visit('/login')
        ->resize(375, 812)
        ->assertPresent('#email')
        ->assertPresent('#password')
        ->assertPresent('#loginBtn')
        ->assertSee('Email or Phone Number');
})->group('e2e', 'e2e-phase-0', 'e2e-phase-10');

test('account activation page renders and activates account with password', function (): void {
    $rawToken = 'e2eActToken1234567890abcdef';
    $hashed = hash('sha256', $rawToken);

    $user = \App\Domains\Users\Models\User::factory()->therapist()->create([
        'email' => 'e2e-activation-user@example.com',
        'password' => bcrypt('TemporaryInitial123!'),
        'account_claimed_at' => null,
        'is_active' => true,
    ]);
    \App\Domains\Therapists\Models\TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
    ]);

    $tokenRecord = \App\Domains\PatientPortal\Models\AccountActivationToken::query()->create([
        'user_id' => $user->id,
        'token_hash' => $hashed,
        'expires_at' => now()->addDays(2),
        'consumed_at' => null,
    ]);

    $page = visit('/activate/'.$rawToken);
    $page->assertSee('Create a password to activate your account')
        ->assertPresent('#password')
        ->assertPresent('#password_confirmation');

    AuthBrowser::prepareLoginForm($page);

    $page->type('#password', 'ValidSecretPass123!')
        ->type('#password_confirmation', 'ValidSecretPass123!');

    DomClick::selector($page, 'button[type="submit"]');
    $page->wait(2);
    $page->assertPathIs('/login')
        ->assertSee('Log in');

    expect($tokenRecord->fresh()->isConsumed())->toBeTrue();
})->group('e2e', 'e2e-phase-0');
