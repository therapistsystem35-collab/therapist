<?php

declare(strict_types=1);

use App\Filament\Physio\Pages\Analysis;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;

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

it('vendors Chart.js 4.4.1 locally with a checksum matching the published cdnjs integrity', function (): void {
    $path = public_path(config('vendor-assets.chart_js'));

    expect(file_exists($path))->toBeTrue();

    $bytes = file_get_contents($path);

    expect($bytes)->not->toBeFalse();

    $digest = base64_encode(hash('sha384', $bytes, true));

    expect("sha384-{$digest}")->toBe('sha384-dug+JxfBvklEQdJ4AYuBBAIScUz0bVN73xpy273gcAwHjb3qI0fXmuYNaNfdyYJG');
});

it('renders self-hosted Chart.js on the analytics page without integrity attributes', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $html = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->html();

    $chartJsUrl = asset(config('vendor-assets.chart_js'));

    expect($html)
        ->toContain($chartJsUrl)
        ->toMatch('/<script(?=[^>]*data-navigate-once)[^>]*src="[^"]*'.preg_quote(parse_url($chartJsUrl, PHP_URL_PATH) ?: $chartJsUrl, '/').'/')
        ->not->toContain('integrity="'.$chartJsUrl.'"')
        ->not->toContain('crossorigin="anonymous"');
});

it('applies nonce and self-hosted URL in the analytics dynamic Chart.js loader', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $html = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->html();

    $chartJsUrl = asset(config('vendor-assets.chart_js'));

    expect($html)
        ->toContain($chartJsUrl)
        ->toContain('script.nonce = csp.nonce')
        ->toContain('script.setAttribute(')
        ->toContain('data-navigate-once')
        ->not->toContain('script.integrity = chartJs.integrity')
        ->not->toContain('script.crossOrigin = chartJs.crossorigin');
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
        ->toContain('window.__theralinkCsp')
        ->toContain(asset(config('vendor-assets.chart_js')))
        ->toMatch('/<script(?=[^>]*data-navigate-once)[^>]*chart\\.umd\\.js/');

    expect(Vite::cspNonce())->not->toBeNull()->not->toBe('');
});
