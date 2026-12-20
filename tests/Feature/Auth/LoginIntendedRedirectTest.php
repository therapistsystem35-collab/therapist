<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('sends a logged-out therapist to the subscription page they asked for after login', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'intended.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->get('/physio-dashboard/subscription')->assertRedirect(url('/login'));

    $this->post('/login', withTurnstile([
        'email' => 'intended.therapist@theralink.test',
        'password' => 'password',
    ]))->assertRedirect(url('/physio-dashboard/subscription'));

    $this->assertAuthenticatedAs($therapist);
});

it('ignores an intended URL outside the patient home and lands on the patient dashboard', function (): void {
    $patient = User::factory()->patient()->create([
        'email' => 'intended.patient@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    $this->withSession(['url.intended' => url('/admin-dashboard')])
        ->post('/login', withTurnstile([
            'email' => 'intended.patient@theralink.test',
            'password' => 'password',
        ]))
        ->assertRedirect('/patient-dashboard');

    $this->assertAuthenticatedAs($patient);
});
