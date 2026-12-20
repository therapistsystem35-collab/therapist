<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Vite;

it('sends a report-only CSP header on HTML responses', function (): void {
    config(['csp.report_only' => true]);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)
        ->get('/physio-dashboard/analysis')
        ->assertSuccessful();

    expect($response->headers->has('Content-Security-Policy-Report-Only'))->toBeTrue()
        ->and($response->headers->has('Content-Security-Policy'))->toBeFalse();
});

it('sends an enforcing CSP header when report-only is disabled', function (): void {
    config(['csp.report_only' => false]);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)
        ->get('/physio-dashboard/analysis')
        ->assertSuccessful();

    expect($response->headers->has('Content-Security-Policy'))->toBeTrue()
        ->and($response->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse();
});

it('builds CSP directives with nonce, Turnstile, Tabler, bunny fonts, and interim tradeoffs', function (): void {
    config(['csp.report_only' => true]);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)
        ->get('/physio-dashboard/analysis')
        ->assertSuccessful();

    $policy = (string) $response->headers->get('Content-Security-Policy-Report-Only');
    $nonce = Vite::cspNonce();

    expect($nonce)->not->toBeNull()->not->toBe('')
        ->and($policy)->toContain("default-src 'self'")
        ->and($policy)->toContain("'nonce-{$nonce}'")
        ->and($policy)->toContain('https://challenges.cloudflare.com')
        ->and($policy)->toContain("style-src 'self' https://cdn.jsdelivr.net 'unsafe-inline' https://fonts.bunny.net")
        ->and($policy)->toContain("font-src 'self' data: https://cdn.jsdelivr.net https://fonts.bunny.net")
        ->and($policy)->toContain('https://ui-avatars.com')
        ->and($policy)->toContain('https://flagcdn.com')
        ->and(config('csp.img_src'))->toContain('https://flagcdn.com')
        ->and($policy)->toContain("script-src-attr 'none'")
        ->and($policy)->not->toContain("'unsafe-eval'");
});

it('includes the Vite dev origin only in the local environment', function (): void {
    config(['csp.report_only' => true, 'csp.vite_dev_origin' => 'http://localhost:5173']);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $originalEnv = $this->app['env'];
    $this->app['env'] = 'local';

    $localPolicy = (string) $this->actingAs($user)
        ->get('/physio-dashboard/analysis')
        ->assertSuccessful()
        ->headers
        ->get('Content-Security-Policy-Report-Only');

    $this->app['env'] = 'production';

    $productionPolicy = (string) $this->actingAs($user)
        ->get('/physio-dashboard/analysis')
        ->assertSuccessful()
        ->headers
        ->get('Content-Security-Policy-Report-Only');

    $this->app['env'] = $originalEnv;

    expect($localPolicy)->toContain('http://localhost:5173')
        ->and($localPolicy)->toContain('ws://localhost:5173')
        ->and($productionPolicy)->not->toContain('http://localhost:5173')
        ->and($productionPolicy)->not->toContain('ws://localhost:5173');
});

it('nonces plain inline script tags on portal pages', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $html = $this->actingAs($user)
        ->get('/physio-dashboard/analysis')
        ->assertSuccessful()
        ->getContent();

    expect($html)->toMatch('/<script[^>]+nonce="[^"]+"/');
});

it('includes fonts.bunny.net on guest auth pages', function (): void {
    config(['csp.report_only' => true]);

    $response = $this->get('/login')
        ->assertSuccessful();

    $policy = (string) $response->headers->get('Content-Security-Policy-Report-Only');

    expect($policy)->toContain('https://fonts.bunny.net');
});
