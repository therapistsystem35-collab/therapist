<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use Illuminate\Http\Request;

function expectNoStoreHeaders(\Illuminate\Testing\TestResponse $response): void
{
    $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));

    expect($cacheControl)->toContain('no-store')
        ->and($cacheControl)->toContain('no-cache')
        ->and($cacheControl)->toContain('must-revalidate')
        ->and($cacheControl)->toContain('private')
        ->and($response->headers->get('Pragma'))->toBe('no-cache');

    $expires = (string) $response->headers->get('Expires');
    expect($expires === '0' || strtotime($expires) <= time())->toBeTrue();
}

function patientPortalContext(): array
{
    $therapist = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);

    return compact('patientUser', 'patient', 'profile');
}

it('adds no-store headers to admin panel html responses', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/notifications')->assertOk();

    expectNoStoreHeaders($response);
});

it('adds no-store headers to physio panel html responses', function (): void {
    config(['theralink.react_preview' => false]);
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $response = $this->actingAs($therapist)->get('/physio-dashboard/notifications')->assertOk();

    expectNoStoreHeaders($response);
});

it('adds no-store headers to patient panel html responses', function (): void {
    ['patientUser' => $patientUser] = patientPortalContext();

    $response = $this->actingAs($patientUser)->get('/patient-dashboard/notifications')->assertOk();

    expectNoStoreHeaders($response);
});

it('adds no-store headers to inline patient pdf responses', function (): void {
    ['patientUser' => $patientUser, 'patient' => $patient] = patientPortalContext();

    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'report_generated_at' => now()->subDay(),
    ]);

    $response = $this->actingAs($patientUser)
        ->get(route('filament.patient.report.case.view', EncryptedId::encode($case->id)))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expectNoStoreHeaders($response);
});

it('adds no-store headers to authenticated physio json responses', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $response = $this->actingAs($therapist)
        ->getJson(route('api.physio.exercises.index'))
        ->assertOk();

    expectNoStoreHeaders($response);
});

it('adds no-store headers to logout redirects', function (): void {
    $user = User::factory()->patient()->create(['is_active' => true]);

    $response = $this->actingAs($user)->post('/logout')->assertRedirect('/login');

    expectNoStoreHeaders($response);
});

it('adds no-store and X-Robots-Tag headers to the guest login page', function (): void {
    $response = $this->get('/login')->assertOk();

    expectNoStoreHeaders($response);
    expect($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
    $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('adds no-store and X-Robots-Tag headers to forgot-password', function (): void {
    $response = $this->get('/forgot-password')->assertOk();

    expectNoStoreHeaders($response);
    expect($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
});

it('bypasses asset-like paths explicitly', function (): void {
    $middleware = new PreventSensitiveResponseCaching;
    $request = Request::create('/build/assets/app.css', 'GET');

    $response = $middleware->handle($request, static fn () => response('asset'));

    $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));

    expect($cacheControl)->not->toContain('no-store')
        ->and($response->headers->get('Pragma'))->not->toBe('no-cache')
        ->and($response->headers->get('Expires'))->not->toBe('0')
        ->and($response->headers->get('X-Robots-Tag'))->toBeNull();
});

it('covers livewire update requests used for panel exports and updates', function (): void {
    $middleware = new PreventSensitiveResponseCaching;
    $request = Request::create('/livewire/update', 'POST');

    $response = $middleware->handle($request, static fn () => response()->json(['ok' => true]));

    $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));

    expect($cacheControl)->toContain('no-store')
        ->and($cacheControl)->toContain('no-cache')
        ->and($cacheControl)->toContain('must-revalidate')
        ->and($cacheControl)->toContain('private')
        ->and($response->headers->get('Pragma'))->toBe('no-cache')
        ->and($response->headers->get('X-Robots-Tag'))->toBeNull();

    $expires = (string) $response->headers->get('Expires');
    expect($expires === '0' || strtotime($expires) <= time())->toBeTrue();
});

it('adds X-Robots-Tag on auth paths via middleware unit path', function (): void {
    $middleware = new PreventSensitiveResponseCaching;
    $request = Request::create('/activate/example-token', 'GET');

    $response = $middleware->handle($request, static fn () => response('ok'));

    $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));

    expect($cacheControl)->toContain('no-store')
        ->and($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
});

it('adds short public cache headers to guest about and policies pages', function (): void {
    $about = $this->get('/en/about')->assertOk();
    $policies = $this->get('/ar/policies')->assertOk();

    foreach ([$about, $policies] as $response) {
        $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));

        expect($cacheControl)->toContain('public')
            ->and($cacheControl)->toContain('max-age=300')
            ->and($cacheControl)->toContain('s-maxage=600')
            ->and($cacheControl)->toContain('stale-while-revalidate=86400')
            ->and($cacheControl)->not->toContain('no-store')
            ->and($response->headers->get('Vary'))->toBe('Cookie, Accept-Encoding')
            ->and($response->headers->get('Pragma'))->toBeNull();
    }
});

it('adds no-store headers to authenticated about and policies pages', function (): void {
    $patient = User::factory()->patient()->create(['is_active' => true]);

    expectNoStoreHeaders($this->actingAs($patient)->get('/en/about')->assertOk());
    expectNoStoreHeaders($this->actingAs($patient)->get('/en/policies')->assertOk());
});

it('does not add short public cache to guest home or contact pages', function (): void {
    expectNoStoreHeaders($this->get(route('public.home', ['locale' => 'en']))->assertOk());
    expectNoStoreHeaders($this->get(route('contact.show', ['locale' => 'en']))->assertOk());
});
