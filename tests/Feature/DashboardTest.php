<?php

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

test('guests are redirected to the login page when visiting Filament panel', function () {
    $response = $this->get('/physio-dashboard');
    $response->assertRedirect('/login');
});

test('authenticated physio users can access the Filament dashboard', function () {
    $user = User::factory()->therapist()->create();

    TherapistProfile::factory()
        ->physicalTherapist()
        ->for($user)
        ->create();

    $this->actingAs($user);

    $response = $this->get('/physio-dashboard');
    $response->assertSuccessful();
});