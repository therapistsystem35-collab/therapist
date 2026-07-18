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
        ->assertSee('Search pages…', false)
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
        ->assertSee('Search pages…', false)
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

    expect($html)->toContain('fi-sidebar-header-logo-ctn');
    expect($html)->toContain('fi-logo');

    preg_match('/class="fi-topbar-start"(.*?)class="fi-topbar-end"/s', $html, $matches);

    expect($matches[1] ?? '')->not->toContain('fi-logo');
});
