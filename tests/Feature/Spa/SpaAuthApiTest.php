<?php

declare(strict_types=1);

use App\Core\Security\DTO\TurnstileVerificationResult;
use App\Core\Security\Interface\Services\ITurnstileService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->app->bind(
        ITurnstileService::class,
        fn () => new class implements ITurnstileService
        {
            public function verify(string $token, ?string $remoteIp = null): TurnstileVerificationResult
            {
                return new TurnstileVerificationResult(success: true, errorCodes: []);
            }
        },
    );
});

it('rejects unauthenticated session probes with 401 json', function (): void {
    $this->getJson('/api/auth/session')
        ->assertUnauthorized()
        ->assertJson(['message' => 'Unauthenticated.']);
});

it('logs in a therapist via fortify json and returns spa home', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'spa.therapist@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    $this->postJson('/login', withTurnstile([
        'email' => 'spa.therapist@theralink.test',
        'password' => 'password',
    ]))
        ->assertOk()
        ->assertJsonPath('user.email', 'spa.therapist@theralink.test')
        ->assertJsonPath('user.role', 'therapist')
        ->assertJsonPath('home', '/physio');

    $this->assertAuthenticatedAs($therapist);

    $this->getJson('/api/auth/session')
        ->assertOk()
        ->assertJsonPath('user.id', $therapist->id)
        ->assertJsonPath('home', '/physio');
});

it('logs out an authenticated spa session via fortify json', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'spa.admin@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->postJson('/logout')
        ->assertOk()
        ->assertJsonPath('ok', true);

    $this->assertGuest();
});

it('rejects invalid fortify json login credentials with validation json', function (): void {
    User::factory()->admin()->create([
        'email' => 'spa.bad@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    $this->postJson('/login', withTurnstile([
        'email' => 'spa.bad@theralink.test',
        'password' => 'wrong-password',
    ]))->assertStatus(422);
});

it('signals two-factor challenge as json when 2fa is enabled', function (): void {
    if (! \Laravel\Fortify\Features::canManageTwoFactorAuthentication()) {
        $this->markTestSkipped('Two-factor authentication is not enabled.');
    }

    $user = User::factory()->withTwoFactor()->admin()->create([
        'email' => 'spa.2fa@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    $this->postJson('/login', withTurnstile([
        'email' => 'spa.2fa@theralink.test',
        'password' => 'password',
    ]))
        ->assertOk()
        ->assertExactJson(['two_factor' => true]);

    $this->assertGuest();
    expect(session('login.id'))->toBe($user->id);
});
