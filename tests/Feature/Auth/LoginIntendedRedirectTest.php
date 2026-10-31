<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('sends a logged-out therapist to the SPA path they asked for after login', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'intended.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->withSession(['url.intended' => url('/app/physio/subscription')])
        ->post('/login', withTurnstile([
            'email' => 'intended.therapist@theralink.test',
            'password' => 'password',
        ]))
        ->assertRedirect(url('/app/physio/subscription'));

    $this->assertAuthenticatedAs($therapist);
});

it('ignores an intended URL outside the patient home and lands on the patient SPA home', function (): void {
    $patient = User::factory()->patient()->create([
        'email' => 'intended.patient@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    $this->withSession(['url.intended' => url('/app/admin')])
        ->post('/login', withTurnstile([
            'email' => 'intended.patient@theralink.test',
            'password' => 'password',
        ]))
        ->assertRedirect('/app/patient');

    $this->assertAuthenticatedAs($patient);
});
