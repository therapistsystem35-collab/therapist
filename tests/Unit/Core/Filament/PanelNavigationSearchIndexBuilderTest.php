<?php

declare(strict_types=1);

use App\Core\Filament\PanelNavigationSearchIndexBuilder;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Filament\Facades\Filament;

it('indexes admin sidebar pages and excludes external links', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $pages = app(PanelNavigationSearchIndexBuilder::class)->build();
    $labels = collect($pages)->pluck('label')->all();
    $urls = collect($pages)->pluck('url')->all();

    expect($labels)
        ->toContain('Dashboard')
        ->toContain('Patients')
        ->toContain('Settings')
        ->toContain('Storage')
        ->not->toContain('Logs'); // legacy external logs URL - excluded from in-app search

    foreach ($urls as $url) {
        expect($url)
            ->not->toContain('{')
            ->not->toStartWith('http://localhost:4005')
            ->not->toStartWith('http://127.0.0.1:4005');
    }
});

it('indexes physio sidebar pages without patient detail routes', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    // Unit CI has no npm build — skip Vite manifest while still asserting the search index HTML.
    $this->withoutVite();

    $html = $this->actingAs($therapist)
        ->get('/physio-dashboard')
        ->assertOk()
        ->getContent();

    preg_match("/panelPageSearch\\(\\{ pages: JSON\\.parse\\('([^']+)'\\) \\}\\)/", $html, $matches);

    expect($matches[1] ?? '')->not->toBe('');

    $pages = json_decode((string) json_decode('"'.$matches[1].'"'), true, flags: JSON_THROW_ON_ERROR);
    $labels = collect($pages)->pluck('label')->all();
    $urls = collect($pages)->pluck('url')->all();

    expect($labels)
        ->toContain('Dashboard')
        ->toContain('Appointments')
        ->toContain('My Income')
        ->toContain('Notifications');

    foreach ($urls as $url) {
        expect($url)
            ->not->toContain('patient-detail')
            ->not->toContain('patient-profile')
            ->not->toContain('{');
    }
});
