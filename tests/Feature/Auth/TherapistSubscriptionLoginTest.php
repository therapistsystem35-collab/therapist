<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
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

it('allows grace-window therapist login and redirects to the dashboard', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = User::factory()->therapist()->create([
        'email' => 'grace.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDay(),
    ]);

    $this->post('/login', withTurnstile([
        'email' => 'grace.therapist@theralink.test',
        'password' => 'password',
    ]))->assertRedirect('/physio-dashboard');

    $this->assertAuthenticatedAs($therapist);

    Carbon::setTestNow();
});

it('allows locked-out therapist login and redirects to subscription', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = User::factory()->therapist()->create([
        'email' => 'locked.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDays(5),
    ]);

    $this->post('/login', withTurnstile([
        'email' => 'locked.therapist@theralink.test',
        'password' => 'password',
    ]))->assertRedirect(TherapistSubscriptionGuard::subscriptionPath());

    $this->assertAuthenticatedAs($therapist);

    Carbon::setTestNow();
});

it('allows grace-window therapists to use the dashboard without redirect', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = User::factory()->therapist()->create([
        'email' => 'grace.session@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subHour(),
    ]);

    $this->actingAs($therapist);

    $this->get('/physio-dashboard')->assertOk();

    $this->assertAuthenticatedAs($therapist);

    Carbon::setTestNow();
});

it('lets a therapist past the grace view the dashboard but not write, without logging them out', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = User::factory()->therapist()->create([
        'email' => 'session.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    // Just past the grace period: the lock starts exactly when grace ends.
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS)->subHour(),
    ]);

    $this->actingAs($therapist);

    $this->get('/physio-dashboard')->assertOk();
    $this->postJson('/api/physio/exercises', [])
        ->assertForbidden()
        ->assertJson(['message' => TherapistSubscriptionGuard::blockedMessage()]);

    $this->assertAuthenticatedAs($therapist);

    Carbon::setTestNow();
});

it('returns 403 json for locked-out therapists on physio api routes', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = User::factory()->therapist()->create([
        'email' => 'api.locked@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDays(5),
    ]);

    $this->actingAs($therapist);

    $this->getJson(route('api.physio.exercises.index'))->assertOk();
    $this->postJson('/api/physio/exercises', [])
        ->assertForbidden()
        ->assertJson([
            'message' => TherapistSubscriptionGuard::blockedMessage(),
        ]);

    $this->assertAuthenticatedAs($therapist);

    Carbon::setTestNow();
});

it('allows physio api routes during post-expiry grace', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = User::factory()->therapist()->create([
        'email' => 'api.grace@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDay(),
    ]);

    $this->actingAs($therapist)->getJson(route('api.physio.exercises.index'))->assertOk();

    Carbon::setTestNow();
});

it('still blocks inactive therapists at login', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'inactive.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => false,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->post('/login', withTurnstile([
        'email' => 'inactive.therapist@theralink.test',
        'password' => 'password',
    ]))->assertRedirect('/login');

    $this->assertGuest();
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
