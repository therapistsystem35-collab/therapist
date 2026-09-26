<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use App\Filament\Physio\Pages\Dashboard;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;

function assertNoBodyStylesheets(string $html): void
{
    preg_match('/<body[^>]*>(.*)<\/body>/si', $html, $body);
    preg_match_all('/<link[^>]+stylesheet[^>]*>/i', $body[1] ?? '', $links);

    expect($links[0])->toBeEmpty();
}

function assertHeadContainsCss(string $html, string $needle): void
{
    preg_match('/<head>(.*?)<\/head>/si', $html, $head);

    expect($head[1] ?? '')->toContain($needle);
}

function assertHeadDoesNotContainCss(string $html, string $needle): void
{
    preg_match('/<head>(.*?)<\/head>/si', $html, $head);

    expect($head[1] ?? '')->not->toContain($needle);
}

function assertHeadCssLinkCount(string $html, string $needle, int $expected): void
{
    preg_match('/<head>(.*?)<\/head>/si', $html, $head);

    expect(substr_count($head[1] ?? '', $needle))->toBe($expected);
}

function physioStyleTherapist(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

it('serves admin patients page stylesheets from head not body', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)->get('/admin-dashboard/patients')->assertOk()->getContent();

    assertHeadContainsCss($html, 'patients.css');
    assertHeadContainsCss($html, 'form-modal.css');
    assertNoBodyStylesheets($html);
});

it('serves admin ai brief limits stylesheets from head not body', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)->get('/admin-dashboard/ai-brief-limits')->assertOk()->getContent();

    assertHeadContainsCss($html, 'ai-brief-limits.css');
    assertHeadContainsCss($html, 'form-modal.css');
    assertNoBodyStylesheets($html);
});

it('serves admin ai usage stylesheets from head not body', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)->get('/admin-dashboard/ai-usage')->assertOk()->getContent();

    assertHeadContainsCss($html, 'ai-usage.css');
    assertNoBodyStylesheets($html);
});

it('serves physio appointments page stylesheets from head not body', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $html = $this->actingAs($therapist)->get('/physio-dashboard/appointments')->assertOk()->getContent();

    assertHeadContainsCss($html, 'appointments.css');
    assertHeadContainsCss($html, 'theme-tokens.css');
    assertHeadContainsCss($html, 'form-modal.css');
    assertHeadContainsCss($html, 'physio-pcd-components.css');
    assertHeadContainsCss($html, 'daily-briefing.css');
    assertHeadDoesNotContainCss($html, 'patientCaseDetail.css');
    assertHeadDoesNotContainCss($html, 'dashboard.css');
    expect($html)->toContain('window.theralinkPhysioTheme')
        ->and($html)->toContain('fi-panel-physio');
    assertNoBodyStylesheets($html);
});

it('serves patient profile and notifications stylesheets from head not body', function (): void {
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
    assertHeadContainsCss($notifications, 'notifications.css');
    assertHeadContainsCss($notifications, 'form-modal.css');
    assertHeadContainsCss($notifications, 'patient-panel.css');
    assertNoBodyStylesheets($notifications);

    $profile = $this->actingAs($patientUser)->get('/patient-dashboard/profile')->assertOk()->getContent();
    assertHeadContainsCss($profile, 'profile.css');
    assertHeadContainsCss($profile, 'form-modal.css');
    assertNoBodyStylesheets($profile);
});

it('serves physio dashboard stylesheets scoped to dashboard bundle plus global modal css', function (): void {
    $therapist = physioStyleTherapist();

    $html = $this->actingAs($therapist)->get(Dashboard::getUrl(panel: 'physio'))->assertOk()->getContent();

    assertHeadContainsCss($html, 'dashboard.css');
    assertHeadContainsCss($html, 'theme-tokens.css');
    assertHeadContainsCss($html, 'daily-briefing.css');
    assertHeadCssLinkCount($html, 'form-modal.css', 1);
    assertHeadDoesNotContainCss($html, 'patientCaseDetail.css');
    assertHeadDoesNotContainCss($html, 'physio-pcd-components.css');
    assertNoBodyStylesheets($html);
});

it('serves physio analysis stylesheets with pcd bundle plus global modal css', function (): void {
    $therapist = physioStyleTherapist();

    $html = $this->actingAs($therapist)->get(Analysis::getUrl(panel: 'physio'))->assertOk()->getContent();

    assertHeadContainsCss($html, 'physio-pcd-components.css');
    assertHeadContainsCss($html, 'analytics.css');
    assertHeadContainsCss($html, 'daily-briefing.css');
    assertHeadCssLinkCount($html, 'form-modal.css', 1);
    assertHeadDoesNotContainCss($html, 'patientCaseDetail.css');
    assertHeadDoesNotContainCss($html, 'dashboard.css');
    assertNoBodyStylesheets($html);
});

it('serves physio case detail with stable patient-flow stylesheets', function (): void {
    $therapist = physioStyleTherapist();
    $patient = makePatient((int) $therapist->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $url = PatientCaseDetail::getUrl([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ], panel: 'physio');

    $html = $this->actingAs($therapist)->get($url)->assertOk()->getContent();

    assertHeadContainsCss($html, 'patientCaseDetail.css');
    assertHeadContainsCss($html, 'physio-pcd-components.css');
    assertHeadCssLinkCount($html, 'form-modal.css', 1);
    assertHeadDoesNotContainCss($html, 'dashboard.css');
    assertNoBodyStylesheets($html);
});
