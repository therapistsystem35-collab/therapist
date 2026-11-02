<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Vite;

it('computes matching sha384 integrity hashes for pinned CDN resources', function (): void {
    $resources = config('cdn-resources');

    expect($resources)->toBeArray();

    foreach ($resources as $name => $asset) {
        $bytes = file_get_contents($asset['url']);

        expect($bytes)->not->toBeFalse("Failed to fetch CDN resource [{$name}].");

        $digest = base64_encode(hash('sha384', $bytes, true));

        expect($asset['integrity'])->toBe("sha384-{$digest}");
    }
});

it('does not load Tabler icons-webfont on the physio patients page', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $html = $this->actingAs($user)
        ->get('/physio-dashboard/patients')
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->not->toContain('@tabler/icons-webfont')
        ->not->toContain('tabler-icons.min.css')
        ->and(config('cdn-resources'))->not->toHaveKey('tabler_icons_webfont');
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
