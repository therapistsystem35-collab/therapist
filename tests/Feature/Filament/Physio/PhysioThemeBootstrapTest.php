<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Filament\Facades\Filament;

function physioBootstrapTherapist(string $theme): User
{
    $user = User::factory()->therapist()->create();

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'panel_theme' => $theme,
    ]);

    assignTherapistBasicAutomationPlan($user);

    return $user;
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('physio'));
});

it('renders the persisted theme on the first physio page load and binds spa navigation re-sync', function (): void {
    $therapist = physioBootstrapTherapist('dark');

    $html = $this->actingAs($therapist)
        ->get('/physio-dashboard')
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-physio-laralcn-shell')
        ->toContain('data-theme="dark"')
        ->toContain("document.addEventListener('livewire:navigated', syncThemeFromDom)")
        ->toContain('physio-theme-applied')
        ->toContain('applyFavicon');
});

it('does not leak one therapists persisted theme into another therapists fresh login response', function (): void {
    $darkTherapist = physioBootstrapTherapist('dark');
    $whiteTherapist = physioBootstrapTherapist('white');

    $darkHtml = $this->actingAs($darkTherapist)
        ->get('/physio-dashboard')
        ->assertOk()
        ->getContent();

    auth()->logout();

    $whiteHtml = $this->actingAs($whiteTherapist)
        ->get('/physio-dashboard')
        ->assertOk()
        ->getContent();

    expect($darkHtml)
        ->toContain('data-theme="dark"')
        ->not->toContain('data-theme="white"');

    expect($whiteHtml)
        ->toContain('data-theme="white"')
        ->not->toContain('data-theme="dark"');
});

it('renders the colored dashboard wordmark asset for the white theme sidebar', function (): void {
    $therapist = physioBootstrapTherapist('white');

    $html = $this->actingAs($therapist)
        ->get('/physio-dashboard')
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Images/Logo-dashboards.webp')
        ->toContain('Images/black icon.png')
        ->toContain('laralcn-sidebar-brand-logo--on-light')
        ->toContain('laralcn-sidebar-brand-logo--on-dark')
        ->toContain('laralcn-sidebar-brand-icon--on-light')
        ->toContain('laralcn-sidebar-brand-icon--on-dark');
});

it('renders the white sidebar icon asset for dark and colored themes', function (): void {
    $darkTherapist = physioBootstrapTherapist('dark');
    $coloredTherapist = physioBootstrapTherapist('colored');

    $darkHtml = $this->actingAs($darkTherapist)
        ->get('/physio-dashboard')
        ->assertOk()
        ->getContent();

    auth()->logout();

    $coloredHtml = $this->actingAs($coloredTherapist)
        ->get('/physio-dashboard')
        ->assertOk()
        ->getContent();

    expect($darkHtml)
        ->toContain('Images/white icon.png')
        ->toContain('laralcn-sidebar-brand-icon--on-dark');

    expect($coloredHtml)
        ->toContain('Images/white icon.png')
        ->toContain('laralcn-sidebar-brand-icon--on-dark');
});
