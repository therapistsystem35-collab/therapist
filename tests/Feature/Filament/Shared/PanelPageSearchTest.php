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
        ->assertSee('Appointments', false)
        ->assertSee('/physio-dashboard/appointments', false);
});
