<?php

declare(strict_types=1);

/**
 * React login: JSON POST /login for the SPA, and the login page itself is that host.
 * Blade POST /login stays a redirect — covered again here so the JSON branch cannot replace it.
 */

use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Settings\Support\AdminSettingDefaults;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    $this->withoutVite();
    RateLimiter::clear('login-ip:127.0.0.1');
    Cache::store('database')->flush();
    config(['theralink.react_preview' => true]);
});

it('keeps a browser login as a redirect', function (): void {
    $admin = User::factory()->admin()->create();

    $this->post('/login', withTurnstile([
        'email' => $admin->email,
        'password' => 'password',
    ]))->assertRedirect('/admin-dashboard');

    $this->assertAuthenticatedAs($admin);
});

it('returns the role home as JSON for an admin', function (): void {
    $admin = User::factory()->admin()->create();

    $this->postJson('/login', withTurnstile([
        'email' => $admin->email,
        'password' => 'password',
    ]))->assertOk()->assertJsonPath('redirect', '/admin-dashboard');

    $this->assertAuthenticatedAs($admin);
});

it('returns the physio home as JSON for a physical therapist', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->postJson('/login', withTurnstile([
        'email' => $therapist->email,
        'password' => 'password',
    ]))->assertOk()->assertJsonPath('redirect', '/physio-dashboard');
});

it('returns the patient home as JSON for a phone login', function (): void {
    User::factory()->patient()->create([
        'phone' => '+96171234567',
        'password' => bcrypt('password'),
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);

    $this->postJson('/login', withTurnstile([
        'email' => '+96171234567',
        'password' => 'password',
    ]))->assertOk()->assertJsonPath('redirect', '/patient-dashboard');
});

it('returns two_factor when the account has a confirmed second factor', function (): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->postJson('/login', withTurnstile([
        'email' => $admin->email,
        'password' => 'password',
    ]))->assertOk()->assertJsonPath('two_factor', true);

    $this->assertGuest();
});

it('returns field errors for a wrong password', function (): void {
    $admin = User::factory()->admin()->create();

    $this->postJson('/login', withTurnstile([
        'email' => $admin->email,
        'password' => 'wrong-password',
    ]))->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

    $this->assertGuest();
});

it('returns field errors when the identifier or password is missing', function (): void {
    $this->postJson('/login', withTurnstile([
        'email' => '',
        'password' => '',
    ]))->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
});

it('returns a banner message when the turnstile token is missing', function (): void {
    $this->postJson('/login', [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonPath('message', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE);
});

it('returns the lockout payload while the account is temporarily locked', function (): void {
    $this->freezeTime();

    $user = User::factory()->admin()->create([
        'login_attempts' => 5,
        'locked_until' => now()->addMinutes(5),
    ]);

    $this->postJson('/login', withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]))->assertUnprocessable()
        ->assertJsonPath('lockout.blocked', false)
        ->assertJsonPath('errors.email.0', 'Too many attempts. Try again in 5 minutes.');

    $this->assertGuest();
});

it('returns a blocked lockout when the account is blocked', function (): void {
    $user = User::factory()->admin()->create([
        'login_attempts' => 9,
        'blocked_at' => now(),
        'is_active' => false,
    ]);

    $this->postJson('/login', withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]))->assertUnprocessable()
        ->assertJsonPath('lockout.blocked', true)
        ->assertJsonPath('errors.email.0', 'Too many attempts. Your account is blocked. Contact your administrator.');
});

it('rejects a duplicate JSON login for ten seconds', function (): void {
    $payload = withTurnstile([
        'email' => 'nobody@example.com',
        'password' => 'wrong-password',
    ]);

    $this->postJson('/login', $payload)->assertUnprocessable();

    $this->postJson('/login', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Your request is already being processed. Please wait.');
});

it('returns the suspended message for an inactive account', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => false]);

    $this->postJson('/login', withTurnstile([
        'email' => $admin->email,
        'password' => 'password',
    ]))->assertUnprocessable()
        ->assertJsonPath('message', 'Your account is suspended. Contact your administrator.');

    $this->assertGuest();
});

it('serves the auth host to a guest without a panel shell', function (): void {
    config(['services.turnstile.site_key' => '1x00000000000000000000AA']);

    $response = $this->get('/login')
        ->assertOk()
        ->assertSee('<div id="root"></div>', false)
        ->assertSee('data-portal="auth"', false)
        ->assertSee('Login | TheraLink', false)
        ->assertSee('noindex, nofollow', false)
        ->assertSee('location.hostname==="127.0.0.1"', false);

    $bootstrap = spaDocumentBootstrap($response);

    expect($bootstrap['spa']['turnstileSiteKey'])->toBe('1x00000000000000000000AA')
        ->and($bootstrap['document']['loopbackRedirect'])->toBe(parse_url((string) config('app.url'), PHP_URL_HOST) === 'localhost');
});

it('hands the login page the maintenance notice only while maintenance mode is on', function (): void {
    $setting = AdminSetting::query()->find(1) ?? new AdminSetting(['id' => 1] + AdminSettingDefaults::defaults());
    $setting->id = 1;

    $setting->maintenance_mode = false;
    $setting->save();
    app(IMaintenanceModeRepository::class)->forget();
    expect(spaDocumentBootstrap($this->get('/login'))['spa']['maintenanceNotice'])->toBeNull();

    $setting->maintenance_mode = true;
    $setting->save();
    app(IMaintenanceModeRepository::class)->forget();
    expect(spaDocumentBootstrap($this->get('/login'))['spa']['maintenanceNotice'])
        ->toBe(MaintenanceModeService::BLOCKED_MESSAGE);
});

it('sends a signed-in admin away from /login to the admin home', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/login')->assertRedirect('/admin-dashboard');
});

it('serves login to a guest when the old preview allowlist is set', function (): void {
    config(['theralink.react_preview_emails' => ['allowed@example.com']]);

    $this->get('/login')->assertOk();

    $this->actingAs(User::factory()->admin()->create(['email' => 'other@example.com']))
        ->get('/login')
        ->assertRedirect('/admin-dashboard');
});
