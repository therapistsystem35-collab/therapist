<?php

declare(strict_types=1);

use App\Core\Auth\Models\Session;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('revokes active sessions when an admin deactivates a therapist', function (): void {
    config(['session.driver' => 'database']);

    $profile = TherapistProfile::factory()->create();
    $user = $profile->user;
    $user->update(['is_active' => true]);

    $plan = SubscriptionPlan::factory()->create();
    Subscription::query()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
    ]);

    $oldSessionId = Str::random(40);
    $sessionCookieName = config('session.cookie');

    DB::table('sessions')->insert([
        'id' => $oldSessionId,
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'TestBrowser/1.0',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->timestamp,
    ]);

    $rememberBefore = $user->remember_token;

    app(ToggleTherapistStatusAction::class)->execute((int) $profile->id, false);

    expect(Session::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and($user->fresh()->is_active)->toBeFalse()
        ->and($user->fresh()->remember_token)->not->toBe($rememberBefore);

    $this->withUnencryptedCookie($sessionCookieName, $oldSessionId)
        ->get('/physio-dashboard')
        ->assertRedirect('/login');
});

it('does not revoke sessions when an admin reactivates a therapist', function (): void {
    config(['session.driver' => 'database']);

    $profile = TherapistProfile::factory()->create();
    $user = $profile->user;
    $user->update(['is_active' => false]);

    $plan = SubscriptionPlan::factory()->create();
    Subscription::query()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
    ]);

    $sessionId = Str::random(40);

    DB::table('sessions')->insert([
        'id' => $sessionId,
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'TestBrowser/1.0',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->timestamp,
    ]);

    $rememberBefore = $user->fresh()->remember_token;

    app(ToggleTherapistStatusAction::class)->execute((int) $profile->id, true);

    expect(Session::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(Session::query()->where('id', $sessionId)->exists())->toBeTrue()
        ->and($user->fresh()->is_active)->toBeTrue()
        ->and($user->fresh()->remember_token)->toBe($rememberBefore);
});

it('revokes active sessions when a patient account is deactivated', function (): void {
    config(['session.driver' => 'database']);

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patientUser = User::factory()->patient()->create([
        'is_active' => true,
        'account_claimed_at' => now(),
        'portal_enabled_at' => now(),
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'is_active' => true,
    ]);

    $oldSessionId = Str::random(40);
    $sessionCookieName = config('session.cookie');

    DB::table('sessions')->insert([
        'id' => $oldSessionId,
        'user_id' => $patientUser->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'TestBrowser/1.0',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->timestamp,
    ]);

    app(IPatientService::class)->deactivatePatient((int) $patient->id, (int) $therapist->id);

    expect(Session::query()->where('user_id', $patientUser->id)->count())->toBe(0)
        ->and($patientUser->fresh()->is_active)->toBeFalse();

    $this->withUnencryptedCookie($sessionCookieName, $oldSessionId)
        ->get('/patient-dashboard')
        ->assertRedirect('/login');
});

it('does not revoke sessions when a patient account is reactivated', function (): void {
    config(['session.driver' => 'database']);

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patientUser = User::factory()->patient()->create(['is_active' => false]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'is_active' => false,
    ]);

    $sessionId = Str::random(40);

    DB::table('sessions')->insert([
        'id' => $sessionId,
        'user_id' => $patientUser->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'TestBrowser/1.0',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->timestamp,
    ]);

    $rememberBefore = $patientUser->fresh()->remember_token;

    app(IPatientService::class)->reactivatePatient((int) $patient->id, (int) $therapist->id);

    expect(Session::query()->where('user_id', $patientUser->id)->count())->toBe(1)
        ->and(Session::query()->where('id', $sessionId)->exists())->toBeTrue()
        ->and($patientUser->fresh()->is_active)->toBeTrue()
        ->and($patientUser->fresh()->remember_token)->toBe($rememberBefore);
});
