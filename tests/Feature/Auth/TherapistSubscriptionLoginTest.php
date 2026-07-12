<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('allows therapist login when subscription_ends_at is in the future', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = User::factory()->therapist()->create([
        'email' => 'active.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->post('/login', withTurnstile([
        'email' => 'active.therapist@theralink.test',
        'password' => 'password',
    ]))->assertRedirect('/physio-dashboard');

    $this->assertAuthenticatedAs($therapist);

    Carbon::setTestNow();
});

it('blocks therapist login when subscription_ends_at is in the past', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = User::factory()->therapist()->create([
        'email' => 'expired.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDay(),
    ]);

    $response = $this->post('/login', withTurnstile([
        'email' => 'expired.therapist@theralink.test',
        'password' => 'password',
    ]));

    $response
        ->assertSessionHasErrors(['email'])
        ->assertSessionHas('errors', fn ($errors) => str_contains(
            (string) $errors->first('email'),
            TherapistSubscriptionGuard::blockedMessage(),
        ));

    $this->assertGuest();

    Carbon::setTestNow();
});

it('logs out a therapist with an expired subscription on subsequent requests', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = User::factory()->therapist()->create([
        'email' => 'session.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subHour(),
    ]);

    $this->actingAs($therapist);

    $this->get('/physio-dashboard')
        ->assertRedirect('/login')
        ->assertSessionHas('error', TherapistSubscriptionGuard::blockedMessage());

    $this->assertGuest();

    Carbon::setTestNow();
});

it('allows therapist login when subscription_ends_at is null', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'legacy.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => null,
    ]);

    $this->post('/login', withTurnstile([
        'email' => 'legacy.therapist@theralink.test',
        'password' => 'password',
    ]))->assertRedirect('/physio-dashboard');

    $this->assertAuthenticatedAs($therapist);
});
