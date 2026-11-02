<?php

declare(strict_types=1);

use App\Core\Filament\SpaShellBuilder;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('indexes admin sidebar pages and excludes external links', function (): void {
    $admin = User::factory()->admin()->create();

    $pages = app(SpaShellBuilder::class)->build('admin', $admin)['search'];
    $labels = collect($pages)->pluck('label')->all();
    $urls = collect($pages)->pluck('url')->all();

    expect($labels)
        ->toContain('Dashboard')
        ->toContain('Patients')
        ->toContain('Settings')
        ->toContain('Storage')
        ->not->toContain('Logs');

    foreach ($urls as $url) {
        expect($url)->not->toContain('{');
    }
});

it('indexes physio sidebar pages without patient detail routes', function (): void {
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $pages = app(SpaShellBuilder::class)->build('physio', $therapist)['search'];
    $labels = collect($pages)->pluck('label')->all();
    $urls = collect($pages)->pluck('url')->all();

    expect($labels)
        ->toContain('Dashboard')
        ->toContain('Appointments')
        ->toContain('My Income')
        ->toContain('Notifications')
        ->toContain('Templates');

    foreach ($urls as $url) {
        expect($url)
            ->not->toContain('patient-detail')
            ->not->toContain('patient-profile')
            ->not->toContain('{');
    }
});
