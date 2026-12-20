<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Vite;

it('includes flagcdn.com in the CSP img-src directive', function (): void {
    config(['csp.report_only' => true]);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $policy = (string) $this->actingAs($user)
        ->get('/physio-dashboard/analysis')
        ->assertSuccessful()
        ->headers
        ->get('Content-Security-Policy-Report-Only');

    expect($policy)->toContain('img-src')
        ->and($policy)->toContain('https://flagcdn.com')
        ->and($policy)->toContain('https://ui-avatars.com')
        ->and(config('csp.img_src'))->toContain('https://flagcdn.com');
});

it('keeps the rest of the CSP intact next to the flagcdn img-src entry', function (): void {
    config(['csp.report_only' => true]);

    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $policy = (string) $this->actingAs($user)
        ->get('/physio-dashboard/analysis')
        ->assertSuccessful()
        ->headers
        ->get('Content-Security-Policy-Report-Only');

    $nonce = Vite::cspNonce();

    expect($nonce)->not->toBeNull()->not->toBe('')
        ->and($policy)->toContain("default-src 'self'")
        ->and($policy)->toContain("'nonce-{$nonce}'")
        ->and($policy)->toContain('https://challenges.cloudflare.com')
        ->and($policy)->toContain("script-src-attr 'none'")
        ->and($policy)->not->toContain("'unsafe-eval'");
});
