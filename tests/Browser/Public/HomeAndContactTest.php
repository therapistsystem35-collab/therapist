<?php

declare(strict_types=1);

/**
 * Phase 2 — Public site smoke journeys.
 */

test('public home landing renders hero copy', function (): void {
    visit('/en/home')
        ->assertSee('Connecting therapists and patients')
        ->assertSee('Through organized care.')
        ->assertSee('More time for care.');
})->group('e2e', 'e2e-phase-2');

test('contact form shows success feedback after submit', function (): void {
    $page = visit('/en/contact');

    $page->assertSee('How can we help?');

    $token = $page->attribute('input[name="_contact_token"]', 'value');
    expect($token)->toBeString()->not->toBeEmpty();

    // ContactFormProtection::MINIMUM_AGE_SECONDS = 2
    $page->wait(3);

    $page->fill('#contact-name', 'Jane Therapist')
        ->fill('#contact-email', 'jane@example.com')
        ->fill('#contact-phone', '+961 70 123 456')
        ->select('#contact-enquiry-type', 'plans_and_pricing')
        ->fill('#contact-subject', 'Question about clinic onboarding')
        ->fill('#contact-message', 'I run a therapy practice and would like to learn more about TheraLink plans.')
        ->click('[data-contact-submit]')
        ->assertSee('Thank you. Your message has been received by the TheraLink team.');
})->group('e2e', 'e2e-phase-2');

test('expired activation link shows expired state', function (): void {
    $user = \App\Domains\Users\Models\User::factory()->patient()->create([
        'phone' => '+96171119999',
        'email' => null,
        'is_active' => true,
    ]);

    $url = app(\App\Domains\PatientPortal\Interface\Services\IAccountActivationService::class)
        ->issueActivationUrl($user);

    expect($url)->toMatch('#/activate/[A-Za-z0-9]+$#');
    $token = (string) str($url)->afterLast('/activate/');

    \Illuminate\Support\Carbon::setTestNow(now()->addHours(49));

    try {
        visit('/activate/'.$token)
            ->assertSee('Activation link expired')
            ->assertSee('Back to login');
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
})->group('e2e', 'e2e-phase-2');
