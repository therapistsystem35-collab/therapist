<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('renders the panel page search on the admin dashboard', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard')
        ->assertOk()
        ->assertSee('panel-page-search', false)
        ->assertSee('Search pages', false)
        ->assertSee('panel-page-search__clear', false)
        ->assertSee('Clear search', false)
        ->assertSee('Dashboard', false)
        ->assertSee('/admin-dashboard/patients', false);
});

it('renders the panel page search on the physio dashboard', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $this->actingAs($therapist)
        ->get('/physio-dashboard')
        ->assertOk()
        ->assertSee('panel-page-search', false)
        ->assertSee('Search pages', false)
        ->assertSee('panel-page-search__clear', false)
        ->assertSee('Appointments', false)
        ->assertSee('/physio-dashboard/appointments', false);
});

it('does not render the brand logo in the topbar chrome', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)
        ->get('/admin-dashboard')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('laralcn-sidebar-brand-logo');

    preg_match('/<header class="admin-laralcn-shell__header\b[^"]*"(.*?)<\/header>/s', $html, $matches);

    expect($matches[1] ?? '')
        ->not->toContain('laralcn-sidebar-brand-logo')
        ->not->toContain('fi-logo');
});
