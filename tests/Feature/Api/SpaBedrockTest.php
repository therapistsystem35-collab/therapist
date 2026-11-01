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

// —— /next host route ————————————————————————————————————————————————

it('answers 404 on /next while the preview flag is off, even for guests', function (): void {
    config(['theralink.react_preview' => false]);

    $this->get('/next/physio-dashboard')->assertNotFound();
    $this->actingAs(spaPhysio())->get('/next/physio-dashboard/patients')->assertNotFound();
});

it('sends guests to the login page when the preview is on', function (): void {
    config(['theralink.react_preview' => true]);

    $this->get('/next/physio-dashboard/patients')->assertRedirect('/login');
});

it('serves the SPA host page with the panel classes, csrf meta, nonce and theme bootstrap', function (): void {
    config(['theralink.react_preview' => true]);

    $response = $this->actingAs(spaPhysio(['panel_theme' => 'dark']))
        ->get('/next/physio-dashboard/patients/profile?patient=abc');

    $response->assertOk()
        ->assertSee('<div id="root"></div>', false)
        ->assertSee('class="fi-body fi-panel-physio"', false)
        ->assertSee('name="csrf-token"', false)
        ->assertSee('window.__theralinkSpa', false)
        ->assertSee('\u0022panel\u0022:\u0022physio\u0022', false)
        ->assertSee('\u0022basename\u0022:\u0022\\\\\/next\u0022', false)
        ->assertSee('window.theralinkPhysioTheme', false)
        ->assertSee("html[data-theme='dark']", false)
        ->assertSee('id="theralink-csp-nonce"', false);

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});

it('applies each panel role middleware on /next', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/next/admin-dashboard')->assertOk()->assertSee('fi-panel-admin', false);
    $this->actingAs($admin)->get('/next/physio-dashboard')->assertForbidden();
    $this->actingAs($admin)->get('/next/patient-dashboard')->assertForbidden();

    $this->actingAs(spaPatient())->get('/next/patient-dashboard/profile')
        ->assertOk()
        ->assertSee('fi-panel-patient', false)
        ->assertSee('TheraLink · Patient Portal', false);
});

it('answers 404 for /next paths outside the three panels', function (): void {
    config(['theralink.react_preview' => true]);

    $this->actingAs(User::factory()->admin()->create())->get('/next/something-else')->assertNotFound();
});

it('keeps /next off in production even when the flag is on', function (): void {
    config(['theralink.react_preview' => true]);
    app()->detectEnvironment(fn (): string => 'production');

    try {
        $this->actingAs(spaPhysio())->get('/next/physio-dashboard')->assertNotFound();
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});

it('limits /next to REACT_PREVIEW_EMAILS when the list is set', function (): void {
    $allowed = spaPhysio();
    $other = spaPhysio();
    config([
        'theralink.react_preview' => true,
        'theralink.react_preview_emails' => [strtolower((string) $allowed->email)],
    ]);

    $this->actingAs($allowed)->get('/next/physio-dashboard/patients')->assertOk();
    $this->actingAs($other)->get('/next/physio-dashboard/patients')->assertNotFound();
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
