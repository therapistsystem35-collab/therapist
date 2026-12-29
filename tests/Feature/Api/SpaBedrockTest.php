<?php

declare(strict_types=1);

/**
 * SPA host route, Sanctum stateful /api, role groups.
 */

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

function spaPhysio(array $profile = []): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create($profile);

    return $user;
}

function spaPatient(array $attributes = []): User
{
    $user = User::factory()->patient()->create($attributes);
    Patient::factory()->for($user)->create();

    return $user;
}

beforeEach(function (): void {
    $this->withoutVite();
});

// —— panel host —————————————————————————————————————————————————————

it('sends guests on a live physio url to the login page', function (): void {
    $this->get('/physio-dashboard/patients')->assertRedirect('/login');
});

it('serves the SPA host page with the panel classes, csrf meta, nonce and theme bootstrap', function (): void {
    $response = $this->actingAs(spaPhysio(['panel_theme' => 'dark']))
        ->get('/physio-dashboard/patients/profile?patient=abc');

    $response->assertOk()
        ->assertSee('<div id="root"></div>', false)
        ->assertSee('data-portal="physio"', false)
        ->assertSee('name="csrf-token"', false)
        ->assertSee('window.__theralinkSpa=', false)
        ->assertSee('window.theralinkPhysioTheme=', false)
        ->assertSee('html[data-theme=dark]', false)
        ->assertSee('data-theme="dark"', false)
        ->assertSee('id="theralink-csp-nonce"', false);

    $bootstrap = spaDocumentBootstrap($response);

    expect($bootstrap['spa']['panel'])->toBe('physio')
        ->and($bootstrap['spa']['basename'])->toBe('')
        ->and($bootstrap['document']['theme'])->toBe('dark')
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});

it('applies each panel role middleware on the live urls', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->assertSee('data-portal="admin"', false);
    $this->actingAs($admin)->get('/physio-dashboard')->assertRedirect('/admin-dashboard');

    $this->actingAs(spaPatient())->get('/patient-dashboard/profile')
        ->assertOk()
        ->assertSee('data-portal="patient"', false);
});

it('no longer serves the old /next preview urls', function (): void {
    $this->get('/next/physio-dashboard')->assertNotFound();
    $this->get('/next/login')->assertNotFound();
});

it('does not hide login behind the old preview allowlist', function (): void {
    $allowed = spaPhysio();
    $other = spaPhysio();
    config([
        'theralink.react_preview_emails' => [strtolower((string) $allowed->email)],
    ]);

    $this->get('/login')->assertOk();
    $this->actingAs($allowed)->get('/login')->assertRedirect('/physio-dashboard');
    $this->actingAs($other)->get('/login')->assertRedirect('/physio-dashboard');
});

// —— /api ———————————————————————————————————————————————————————————

it('returns 401 JSON on /api for guests', function (): void {
    $this->getJson('/api/me')->assertUnauthorized();
    $this->getJson('/api/physio/notifications/unread-count')->assertUnauthorized();
});

it('runs /api through Sanctum stateful middleware so the web session and CSRF apply', function (): void {
    $api = app('router')->getMiddlewareGroups()['api'] ?? [];

    expect($api)->toContain(EnsureFrontendRequestsAreStateful::class)
        ->and(config('sanctum.guard'))->toBe(['web']);

    // A request from the SPA origin goes through the stateful stack (session + CSRF) and still 401s as a guest.
    $this->withHeader('Referer', rtrim((string) config('app.url'), '/').'/physio-dashboard')
        ->getJson('/api/me')
        ->assertUnauthorized();
});

it('describes the signed-in user on /api/me without a raw id', function (): void {
    $user = spaPhysio(['panel_theme' => 'white']);

    $response = $this->actingAs($user)->getJson('/api/me')->assertOk();

    $response->assertJsonPath('data.panel', 'physio')
        ->assertJsonPath('data.theme', 'white')
        ->assertJsonPath('data.inbox_channel', 'App.Domains.Users.Models.User.'.$user->id)
        ->assertJsonPath('data.subscription.locked_out', false)
        ->assertJsonMissingPath('data.id');

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');

    $this->actingAs(spaPatient())->getJson('/api/me')
        ->assertJsonPath('data.panel', 'patient')
        ->assertJsonPath('data.theme', 'colored')
        ->assertJsonPath('data.subscription', null);
});

it('applies the panel role middleware to each /api group', function (): void {
    $admin = User::factory()->admin()->create();
    $physio = spaPhysio();
    $patient = spaPatient();

    $this->actingAs($admin)->getJson('/api/admin/notifications/unread-count')
        ->assertOk()->assertJsonPath('data.unread_count', 0);
    $this->actingAs($admin)->getJson('/api/physio/notifications/unread-count')->assertForbidden();

    $this->actingAs($physio)->getJson('/api/physio/notifications/unread-count')->assertOk();
    $this->actingAs($physio)->getJson('/api/patient/notifications/unread-count')->assertForbidden();
    $this->actingAs($physio)->getJson('/api/admin/notifications/unread-count')->assertForbidden();

    $this->actingAs($patient)->getJson('/api/patient/notifications/unread-count')->assertOk();
    $this->actingAs($patient)->getJson('/api/physio/notifications/unread-count')->assertForbidden();
});

it('answers 401 JSON (not a redirect) for an inactive patient on /api', function (): void {
    $patient = spaPatient(['is_active' => false]);

    $this->actingAs($patient)->getJson('/api/patient/notifications/unread-count')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Your account is inactive. Please contact your therapist.');
});

it('lets a read only physio read but not write on /api/physio, and keeps /api/me', function (): void {
    $physio = spaPhysio(['subscription_ends_at' => now()->subDays(30)]);

    $this->actingAs($physio)->getJson('/api/physio/notifications/unread-count')->assertOk();

    $this->actingAs($physio)->postJson('/api/physio/patients', [])
        ->assertForbidden()
        ->assertJsonStructure(['message']);

    $this->actingAs($physio)->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.subscription.locked_out', true);
});
