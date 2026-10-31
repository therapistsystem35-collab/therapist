<?php

declare(strict_types=1);

use App\Core\Auth\Responses\LoginResponse;
use App\Core\Auth\Support\SpaPanelCutover;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;

it('always sends role homes to the React SPA after Phase 5 wipe', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $patient = User::factory()->patient()->create(['is_active' => true]);
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    expect(SpaPanelCutover::enabled())->toBeTrue()
        ->and(LoginResponse::redirectPathForUser($admin))->toBe('/app/admin')
        ->and(LoginResponse::redirectPathForUser($patient))->toBe('/app/patient')
        ->and(LoginResponse::redirectPathForUser($therapist))->toBe('/app/physio')
        ->and(LoginResponse::spaHomeForUser($therapist))->toBe('/physio');
});

it('returns 404 for former Filament panel roots', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);
    $patient = User::factory()->patient()->create(['is_active' => true]);

    $this->actingAs($admin)->get('/admin-dashboard')->assertNotFound();
    $this->actingAs($therapist)->get('/physio-dashboard')->assertNotFound();
    $this->actingAs($patient)->get('/patient-dashboard')->assertNotFound();
});

it('sends locked therapists to the SPA subscription home and allowlists SPA paths', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDays(10),
    ]);

    expect(TherapistSubscriptionGuard::isLockedOut($therapist))->toBeTrue()
        ->and(TherapistSubscriptionGuard::subscriptionPath())->toBe('/app/physio/subscription')
        ->and(LoginResponse::redirectPathForUser($therapist))->toBe('/app/physio/subscription');

    $spaSubscription = Request::create('/app/physio/subscription', 'GET');
    $spaPatients = Request::create('/app/physio/patients', 'GET');
    $apiSubscription = Request::create('/api/physio/subscription', 'GET');

    expect(TherapistSubscriptionGuard::isAllowlistedWhenLockedOut($spaSubscription))->toBeTrue()
        ->and(TherapistSubscriptionGuard::isAllowlistedWhenLockedOut($spaPatients))->toBeFalse()
        ->and(TherapistSubscriptionGuard::isAllowlistedWhenLockedOut($apiSubscription))->toBeTrue();
});

it('honours an SPA intended URL after login', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'cutover.intended@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->withSession(['url.intended' => url('/app/physio/patients')])
        ->post('/login', withTurnstile([
            'email' => 'cutover.intended@theralink.test',
            'password' => 'password',
        ]))
        ->assertRedirect(url('/app/physio/patients'));

    $this->assertAuthenticatedAs($therapist);
});
