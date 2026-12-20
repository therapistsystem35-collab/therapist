<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Vite;

it('does not load Tabler icons-webfont on the physio patients page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $html = $this->actingAs($user)
        ->get('/physio-dashboard/patients')
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->not->toContain('@tabler/icons-webfont')
        ->not->toContain('tabler-icons.min.css');
});

it('assigns a per-request CSP nonce through the web middleware stack', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)
        ->get('/physio-dashboard/analysis')
        ->assertSuccessful();

    $content = $response->getContent();

    expect($content)
        ->toContain('id="theralink-csp-nonce"')
        ->toContain('window.__theralinkCsp');

    expect(Vite::cspNonce())->not->toBeNull()->not->toBe('');
});
