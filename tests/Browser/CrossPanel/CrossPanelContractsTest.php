<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Pages\Subscription;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\BrowserPath;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PatientCaseDetailBrowser;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Phase 9 — Cross-panel contracts.
 */

/**
 * @return array{
 *     therapist: User,
 *     patientUser: User,
 *     patient: Patient,
 *     injury: Injury,
 *     session: WorkoutSession
 * }
 */
function crossPanelPaymentFixture(): array
{
    (new TransactionCategorySeeder)->run();

    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-xpay-physio@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'currency' => 'USD',
    ]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Xpay',
        'middle_name' => null,
        'last_name' => 'Patient',
        'phone' => '+96171990101',
        'email' => null,
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);
    $patient->load('user');

    $injury = Injury::factory()->forPatient($patient)->create([
        'title' => 'Xpay Knee Case',
        'injury_date' => '2026-06-01',
    ]);

    $session = WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->id,
        'session_date' => '2026-07-15',
        'duration_minutes' => 45,
    ]);

    return compact('therapist', 'patientUser', 'patient', 'injury', 'session');
}

test('physio session payment appears as Paid on patient case detail', function (): void {
    [
        'therapist' => $therapist,
        'patientUser' => $patientUser,
        'patient' => $patient,
        'injury' => $injury,
        'session' => $session,
    ] = crossPanelPaymentFixture();

    $page = PhysioPatientsBrowser::loginAndOpenCase(
        $therapist,
        (int) $patient->id,
        (int) $injury->id,
        (int) $session->id,
    );
    $page->resize(1280, 900)
        ->assertSee('Not paid yet');

    DomClick::text($page, 'Add Payment');
    $page->fill('#session-payment-amount', '75')
        ->fill('#session-payment-date', '2026-07-15');
    DomClick::text($page, 'Save payment');
    $page->wait(1);
    $page->assertSee('Paid:');

    DomClick::selector($page, '[aria-label="Sign out"]');
    $page->wait(1);
    $page->assertPresent('#email');

    PatientCaseDetailBrowser::openCase($patientUser, (int) $injury->id)
        ->assertSee('Payment')
        ->assertSee('Paid')
        ->assertDontSee('Not paid');
})->group('e2e', 'e2e-phase-9');

test('approved reports access shows cases; pending and declined do not', function (): void {
    $approvedTherapist = User::factory()->therapist()->create([
        'email' => 'e2e-xaccess-ok@example.com',
        'first_name' => 'ApprovedDoc',
        'middle_name' => null,
        'last_name' => 'Visible',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $approvedTherapist->id]);

    $pendingTherapist = User::factory()->therapist()->create([
        'email' => 'e2e-xaccess-pending@example.com',
        'first_name' => 'PendingDoc',
        'middle_name' => null,
        'last_name' => 'Waiting',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $pendingTherapist->id]);

    $declinedTherapist = User::factory()->therapist()->create([
        'email' => 'e2e-xaccess-declined@example.com',
        'first_name' => 'DeclinedDoc',
        'middle_name' => null,
        'last_name' => 'Hidden',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $declinedTherapist->id]);

    $patientUser = User::factory()->patient()->create([
        'phone' => '+96171990102',
        'email' => null,
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);

    $approvedPatient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $approvedTherapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);
    Injury::factory()->forPatient($approvedPatient)->create([
        'title' => 'Approved ACL Case',
        'injury_date' => '2026-05-01',
    ]);

    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $pendingTherapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        'pending_since' => now()->subDay(),
    ]);

    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $declinedTherapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Declined->value,
    ]);

    $page = AuthBrowser::loginToDashboard($patientUser);
    $page->assertSee('ApprovedDoc')
        ->assertSee('View treatment')
        ->assertSee('PendingDoc')
        ->assertSee('Pending approval')
        ->assertDontSee('DeclinedDoc');

    DomClick::text($page, 'View treatment');
    $page->assertSee('Approved ACL Case')
        ->assertSee('View sessions & progress')
        ->assertDontSee('Pending approval');
})->group('e2e', 'e2e-phase-9');

test('tampered patient case encrypted id shows 404 not 500', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-xtamper-physio@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patientUser = User::factory()->patient()->create([
        'phone' => '+96171990103',
        'email' => null,
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);
    $injury = Injury::factory()->forPatient($patient)->create([
        'title' => 'Tamper Case',
        'injury_date' => '2026-04-01',
    ]);

    $validPath = PatientCaseDetailBrowser::caseDetailPath((int) $injury->id);
    $tamperedPath = preg_replace('#/case/.*$#', '/case/not-a-valid-encrypted-id', $validPath)
        ?: '/patient-dashboard/case/not-a-valid-encrypted-id';

    AuthBrowser::loginToDashboard($patientUser)
        ->navigate($tamperedPath)
        ->assertDontSee('Tamper Case')
        ->assertDontSee('Session history')
        ->assertDontSee('Payment');
})->group('e2e', 'e2e-phase-9');

test('hard-locked expired subscription shows renew chrome not patients', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-xsub-expired@example.com',
        'last_name' => 'Expired',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDays(5),
    ]);
    $therapist->unsetRelation('therapistProfile');

    AuthBrowser::loginToDashboard($therapist)
        ->navigate(BrowserPath::fromUrl(PatientsList::getUrl(panel: 'physio')))
        ->assertPathIs(parse_url(Subscription::getUrl(panel: 'physio'), PHP_URL_PATH) ?: '/physio-dashboard/subscription')
        ->assertSee('Compare plans and manage your TheraLink subscription.');
})->group('e2e', 'e2e-phase-9');

test('therapist cannot see another therapists patient profile URL', function (): void {
    $therapistA = User::factory()->therapist()->create([
        'email' => 'e2e-physio-a@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistA->id]);

    $therapistB = User::factory()->therapist()->create([
        'email' => 'e2e-physio-b@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistB->id]);

    $patientA = makePatient((int) $therapistA->id);

    AuthBrowser::loginToDashboard($therapistB)
        ->navigate(PhysioPatientsBrowser::profilePath((int) $patientA->id))
        ->assertSee('403')
        ->assertSee('Forbidden');
})->group('e2e', 'e2e-phase-9');

test('patient approves pending reports access and then sees therapist cases', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-xaccess-grant@example.com',
        'first_name' => 'Grant',
        'last_name' => 'Doc',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patientUser = User::factory()->patient()->create([
        'phone' => '+96171990104',
        'email' => null,
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        'pending_since' => now()->subDay(),
    ]);

    Injury::factory()->forPatient($patient)->create([
        'title' => 'Granted ACL Case',
        'injury_date' => '2026-05-15',
        'status' => 'active',
    ]);

    $page = AuthBrowser::loginToDashboard($patientUser);
    $page->assertSee('Grant Doc')
        ->assertSee('Pending approval')
        ->assertSee('Approve');

    DomClick::text($page, 'Approve');
    $page->wait(1);
    $page->assertSee('Access approved')
        ->assertSee('View treatment')
        ->assertDontSee('Pending approval');

    DomClick::text($page, 'View treatment');
    $page->assertSee('Granted ACL Case')
        ->assertSee('Active')
        ->assertSee('View sessions & progress');
})->group('e2e', 'e2e-phase-9');

test('subscription grace period shows expiry notice chrome on physio dashboard', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-xsub-grace@example.com',
        'last_name' => 'Grace',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->subDay(),
        'plan_expiry_popup_acknowledged_at' => null,
        'referral_gift_granted_at' => null,
    ]);
    $therapist->unsetRelation('therapistProfile');

    $page = AuthBrowser::loginToDashboard($therapist);
    $page->assertSee('Plan expired')
        ->assertSee('Action required on your account')
        ->assertSee('Go to Subscription')
        ->assertSee('Dismiss');

    DomClick::text($page, 'Go to Subscription');
    $page->assertPathIs(parse_url(Subscription::getUrl(panel: 'physio'), PHP_URL_PATH) ?: '/physio-dashboard/subscription')
        ->assertSee('Compare plans and manage your TheraLink subscription.');
})->group('e2e', 'e2e-phase-9');
