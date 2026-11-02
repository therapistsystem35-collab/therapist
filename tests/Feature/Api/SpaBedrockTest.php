<?php

declare(strict_types=1);

/**
 * React migration Phase 1.4: /next SPA host route, Sanctum stateful /api, role groups.
 */

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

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

it('sends the old panel preview urls to the live panels even when the preview flag is off', function (): void {
    config(['theralink.react_preview' => false]);

    $this->get('/next/physio-dashboard')->assertRedirect('/physio-dashboard');
    $this->actingAs(spaPhysio())->get('/next/physio-dashboard/patients')
        ->assertRedirect('/physio-dashboard/patients');
    $this->actingAs(User::factory()->admin()->create())->get('/next/admin-dashboard')
        ->assertRedirect('/admin-dashboard');
});

it('sends guests on a live physio url to the login page', function (): void {
    $this->get('/physio-dashboard/patients')->assertRedirect('/login');
});

it('serves the SPA host page with the panel classes, csrf meta, nonce and theme bootstrap', function (): void {
    $response = $this->actingAs(spaPhysio(['panel_theme' => 'dark']))
        ->get('/physio-dashboard/patients/profile?patient=abc');

    $response->assertOk()
        ->assertSee('<div id="root"></div>', false)
        ->assertSee('data-portal="physio"', false)
        ->assertDontSee('fi-body', false)
        ->assertDontSee('fi-panel-physio', false)
        ->assertSee('name="csrf-token"', false)
        ->assertSee('window.__theralinkSpa', false)
        ->assertSee('\u0022panel\u0022:\u0022physio\u0022', false)
        ->assertSee('\u0022basename\u0022:\u0022\u0022', false)
        ->assertSee('window.theralinkPhysioTheme', false)
        ->assertSee("html[data-theme='dark']", false)
        ->assertSee('id="theralink-csp-nonce"', false);

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});

it('applies each panel role middleware on the live urls', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->assertSee('data-portal="admin"', false);
    $this->actingAs($admin)->get('/physio-dashboard')->assertRedirect('/admin-dashboard');
    $this->actingAs($admin)->get('/next/patient-dashboard')->assertRedirect('/patient-dashboard');

    $this->actingAs(spaPatient())->get('/next/patient-dashboard/profile')
        ->assertRedirect('/patient-dashboard/profile');
});

it('sends leftover /next paths to the same path without the prefix', function (): void {
    $this->get('/next/something-else')->assertRedirect('/something-else');
    $this->get('/next/login')->assertRedirect('/login');
});

it('keeps old /next bookmarks working in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    try {
        $this->get('/next/login')->assertRedirect('/login');
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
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

    expect($api)->toContain(\Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class)
        ->and(config('sanctum.guard'))->toBe(['web']);

    // A request from the SPA origin goes through the stateful stack (session + CSRF) and still 401s as a guest.
    $this->withHeader('Referer', rtrim((string) config('app.url'), '/').'/next/physio-dashboard')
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

it('blocks a locked-out physio on /api/physio with 403 JSON but keeps /api/me', function (): void {
    $physio = spaPhysio(['subscription_ends_at' => now()->subDays(30)]);

    $this->actingAs($physio)->getJson('/api/physio/notifications/unread-count')
        ->assertForbidden()
        ->assertJsonStructure(['message']);

    $this->actingAs($physio)->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.subscription.locked_out', true);
});
