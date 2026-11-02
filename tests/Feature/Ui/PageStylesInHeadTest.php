<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function assertNoBodyStylesheets(string $html): void
{
    preg_match('/<body[^>]*>(.*)<\/body>/si', $html, $body);
    preg_match_all('/<link[^>]+stylesheet[^>]*>/i', $body[1] ?? '', $links);

    expect($links[0])->toBeEmpty();
}

function physioStyleTherapist(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

it('serves admin panel pages as the React app, without a per-page CSS slot', function (): void {
    $admin = User::factory()->admin()->create();

    foreach ([
        '/admin-dashboard',
        '/admin-dashboard/patients',
        '/admin-dashboard/analytics',
        '/admin-dashboard/exercises',
        '/admin-dashboard/therapists',
        '/admin-dashboard/ai-brief-limits',
        '/admin-dashboard/ai-usage',
    ] as $url) {
        $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();

        expect($html)->toContain('id="root"')
            ->and($html)->toContain('data-portal="admin"')
            ->and($html)->not->toContain('fi-panel-admin')
            ->and($html)->not->toContain('tl-css-slot');
        assertNoBodyStylesheets($html);
    }
});

it('serves physio panel pages as the React app, with the theme bootstrap and no per-page CSS slot', function (): void {
    $therapist = physioStyleTherapist();

    foreach (['/physio-dashboard', '/physio-dashboard/appointments', '/physio-dashboard/patients', '/physio-dashboard/exercises', '/physio-dashboard/analysis'] as $url) {
        $html = $this->actingAs($therapist)->get($url)->assertOk()->getContent();

        expect($html)->toContain('id="root"')
            ->and($html)->toContain('data-portal="physio"')
            ->and($html)->not->toContain('fi-panel-physio')
            ->and($html)->toContain('window.theralinkPhysioTheme')
            ->and($html)->not->toContain('tl-css-slot');
        assertNoBodyStylesheets($html);
    }
});

it('serves the patient panel as the React app, without a per-page CSS slot', function (): void {
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);

    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
    ]);

    $notifications = $this->actingAs($patientUser)->get('/patient-dashboard/notifications')->assertOk()->getContent();
    expect($notifications)->toContain('id="root"')
        ->and($notifications)->toContain('data-portal="patient"')
        ->and($notifications)->not->toContain('fi-panel-patient')
        ->and($notifications)->not->toContain('tl-css-slot');
    assertNoBodyStylesheets($notifications);

    $profile = $this->actingAs($patientUser)->get('/patient-dashboard/profile')->assertOk()->getContent();
    expect($profile)->toContain('id="root"');
    assertNoBodyStylesheets($profile);
});
