<?php

declare(strict_types=1);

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
