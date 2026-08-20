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

test('physio dashboard renders refreshed UI copy and semantic classes', function () {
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

    $response->assertSeeText('Welcome back, Dr. Smith');
    $response->assertSeeText('Ready to help your patients today?');
    $response->assertSeeText("Today's appointments", escape: false);
    $response->assertSeeText('Upcoming sessions');
    $response->assertSeeText('Open cases');
    $response->assertSeeText('Pending follow-ups');
    $response->assertSeeText('No pending follow-ups');
    $response->assertSeeText('Quick actions');
    $response->assertSeeText("Today's schedule", escape: false);
    $response->assertSeeText('Recent patients');

    $response->assertSee('physio-dashboard__stat', false);
    $response->assertSee('physio-dashboard__mid', false);
    $response->assertSee('physio-dashboard__quick-link--patient', false);
    $response->assertSee('physio-dashboard__quick-link--schedule', false);
    $response->assertSee('physio-dashboard__quick-link--notifications', false);
    $response->assertSee('physio-section-card', false);
    $response->assertSee('physio-page-shell', false);
});

test('physio panel wraps all pages in the global page shell', function () {
    $user = User::factory()->therapist()->create();

    TherapistProfile::factory()
        ->physicalTherapist()
        ->for($user)
        ->create();

    $this->actingAs($user);

    $this->get('/physio-dashboard/patients')
        ->assertSuccessful()
        ->assertSee('physio-page-shell', false);
});
