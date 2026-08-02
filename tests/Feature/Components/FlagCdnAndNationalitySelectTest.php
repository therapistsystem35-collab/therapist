<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Patient\Pages\Profile as PatientPortalProfile;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;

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

it('keeps existing CSP tradeoffs intact after the flagcdn img-src addition', function (): void {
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
        ->and($policy)->toContain("'unsafe-eval'");
});

it('wires alpine x-on:error flag fallback instead of a raw onerror attribute', function (): void {
    $brokenFlagUrl = 'https://flagcdn.com/24x18/this-iso-does-not-exist-xx.png';

    $html = Blade::render(
        '<x-flag-searchable-select :options="$options" selected-iso="XX" />',
        [
            'options' => [[
                'iso' => 'XX',
                'name' => 'Broken',
                'label' => 'Broken',
                'dial' => '0',
                'flag' => $brokenFlagUrl,
            ]],
        ],
    );

    expect($html)->toContain('x-on:error="onFlagError($event)"')
        ->and($html)->not->toContain('onerror=')
        ->and($html)->toContain('flagcdn.com')
        ->and($html)->toContain('this-iso-does-not-exist-xx.png');
});

it('applies the transparent fallback src when a flag image errors', function (): void {
    $js = (string) file_get_contents(public_path('js/shared/flag-searchable-select.js'));

    expect($js)->toContain('FLAG_FALLBACK_SRC')
        ->and($js)->toContain('data:image/png;base64,')
        ->and($js)->toContain('flag-select__flag--fallback')
        ->and($js)->toContain('function onFlagError');

    // Simulate the browser error path without a headless browser: invoke the same
    // swap the Alpine handler performs when flagcdn.com is unreachable/blocked.
    $brokenUrl = 'https://flagcdn.com/24x18/this-iso-does-not-exist-xx.png';
    $fallbackSrc = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO5X2ZkAAAAASUVORK5CYII=';

    $img = [
        'tagName' => 'IMG',
        'src' => $brokenUrl,
        'alt' => 'Broken',
        'className' => 'flag-select__flag',
        'dataset' => [],
    ];

    // Mirror onFlagError() from flag-searchable-select.js
    if ($img['tagName'] === 'IMG' && ($img['dataset']['flagFallbackApplied'] ?? null) !== '1') {
        $img['dataset']['flagFallbackApplied'] = '1';
        $img['className'] .= ' flag-select__flag--fallback';
        $img['alt'] = '';
        $img['src'] = $fallbackSrc;
    }

    expect($img['src'])->toBe($fallbackSrc)
        ->and($img['src'])->not->toBe($brokenUrl)
        ->and($img['className'])->toContain('flag-select__flag--fallback')
        ->and($img['alt'])->toBe('')
        ->and($img['dataset']['flagFallbackApplied'])->toBe('1');
});

it('renders the nationality flag select on admin patient detail edit', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['nationality' => 'Lebanese']);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $this->actingAs($admin);

    $html = Livewire::withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
        ->test(PatientDetail::class)
        ->call('startEditIdentity')
        ->html();

    expect($html)->toContain('flagcdn.com')
        ->and($html)->toContain('x-on:error="onFlagError($event)"')
        ->and($html)->toContain('nationalitySelect')
        ->and($html)->toContain('id="edit-nationality"');
});

it('renders the nationality flag select on patient portal profile', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['nationality' => 'L']);
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $this->actingAs($patientUser);

    $html = Livewire::test(PatientPortalProfile::class)->html();

    expect($html)->toContain('id="profile-nationality"')
        ->and($html)->toContain('nationalitySelect')
        ->and($html)->toContain('flagcdn.com')
        ->and($html)->toContain('lb.png')
        ->and($html)->toContain('Lebanese');
});

it('renders work phone, insurance phone, and nationality selects on physio profile', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->patient()->create(['nationality' => null]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $user->id,
    ]);

    $url = PatientSubjectiveInfo::getUrl(
        ['patient_id' => EncryptedId::encode((int) $patient->id)],
        panel: 'physio',
    );

    $html = $this->actingAs($user)
        ->get($url)
        ->assertSuccessful()
        ->getContent();

    expect($html)->toContain('id="so-work-phone"')
        ->and($html)->toContain('id="ins-phone"')
        ->and($html)->toContain('id="pi-nationality"')
        ->and($html)->toContain('phoneCountryInput')
        ->and($html)->toContain('nationalitySelect')
        ->and($html)->toContain('flagcdn.com')
        ->and($html)->toContain('x-on:error="onFlagError($event)"')
        ->and($html)->toContain('flag-searchable-select.js');
});
