<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

test('physio dashboard serves the SPA host shell', function () {
    $user = User::factory()->therapist()->create([
        'last_name' => 'Smith',
    ]);

    TherapistProfile::factory()
        ->physicalTherapist()
        ->for($user)
        ->create();

    $this->actingAs($user);

    $response = $this->get('/physio-dashboard');
    $response->assertSuccessful();
    $response->assertSee('id="root"', false);
    $response->assertSee('data-portal="physio"', false);
    $response->assertSee('window.__theralinkSpa', false);
    $response->assertDontSee('physio-page-shell', false);
    $response->assertDontSee('fi-panel-physio', false);
});

test('physio panel wraps all pages in the SPA host shell', function () {
    $user = User::factory()->therapist()->create();

    TherapistProfile::factory()
        ->physicalTherapist()
        ->for($user)
        ->create();

    $this->actingAs($user);

    $this->get('/physio-dashboard/patients')
        ->assertSuccessful()
        ->assertSee('id="root"', false)
        ->assertSee('data-portal="physio"', false)
        ->assertDontSee('physio-page-shell', false);
});
