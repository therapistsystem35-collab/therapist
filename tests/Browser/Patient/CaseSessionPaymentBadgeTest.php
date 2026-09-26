<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PatientCaseDetailBrowser;

/**
 * Phase 3 — Patient case-detail session payment badges.
 */

/**
 * @return array{
 *     therapist: User,
 *     patientUser: User,
 *     patient: Patient,
 *     injury: Injury,
 *     paidDate: string,
 *     unpaidDate: string
 * }
 */
function patientPaymentBadgeFixture(): array
{
    (new TransactionCategorySeeder)->run();

    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-pay-physio@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'currency' => 'USD',
    ]);

    $patientUser = User::factory()->patient()->create([
        'first_name' => 'Ada',
        'middle_name' => null,
        'last_name' => 'Lovelace',
        'phone' => '+96171990011',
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
        'title' => 'ACL Rehab',
        'injury_date' => '2026-06-01',
    ]);

    $paidDate = '2026-07-10';
    $unpaidDate = '2026-07-11';

    WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->id,
        'session_date' => $paidDate,
    ]);
    WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->id,
        'session_date' => $unpaidDate,
    ]);

    $sessionFees = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();

    Transaction::factory()->income()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'transaction_category_id' => $sessionFees->id,
        'type' => TransactionType::Income->value,
        'description' => sprintf('Session fee — %s — %s', $patient?->fullName() ?? '', $paidDate),
        'amount' => '75.00',
        'transaction_date' => $paidDate,
        'session_date' => $paidDate,
    ]);

    return compact('therapist', 'patientUser', 'patient', 'injury', 'paidDate', 'unpaidDate');
}

test('patient case detail shows Paid and Not paid badges on desktop', function (): void {
    ['patientUser' => $patientUser, 'injury' => $injury] = patientPaymentBadgeFixture();

    PatientCaseDetailBrowser::openCase($patientUser, (int) $injury->id)
        ->assertSee('Session history')
        ->assertSee('Payment')
        ->assertSee('Paid')
        ->assertSee('Not paid');
})->group('e2e', 'e2e-phase-3');

test('patient case detail shows payment badges on mobile cards', function (): void {
    ['patientUser' => $patientUser, 'injury' => $injury] = patientPaymentBadgeFixture();

    $page = PatientCaseDetailBrowser::openCase($patientUser, (int) $injury->id);

    $page->resize(375, 812)
        ->assertSee('Paid')
        ->assertSee('Not paid')
        ->assertSee('Session history');
})->group('e2e', 'e2e-phase-3', 'e2e-phase-10');

test('patient opens and closes session exercises modal', function (): void {
    ['patientUser' => $patientUser, 'injury' => $injury] = patientPaymentBadgeFixture();

    $page = PatientCaseDetailBrowser::openCase($patientUser, (int) $injury->id);

    $page->assertSee('Session history');
    DomClick::selector($page, 'table tbody tr:first-child [aria-label="View exercises"]');
    $page->assertSee('Session exercises');
    DomClick::selector($page, '[aria-label="Close"]');
    $page->assertDontSee('Session exercises');
})->group('e2e', 'e2e-phase-3');

test('patient profile renders identity fields and contact information', function (): void {
    ['patientUser' => $patientUser] = patientPaymentBadgeFixture();

    $page = \Tests\Browser\Support\AuthBrowser::loginToDashboard($patientUser);
    $page->navigate(\Tests\Browser\Support\BrowserPath::fromUrl(\App\Filament\Patient\Pages\Profile::getUrl(panel: 'patient')))
        ->assertSee('Profile')
        ->assertSee('Identity & Contact')
        ->assertPresent('#profile-first-name')
        ->assertPresent('#profile-last-name');
})->group('e2e', 'e2e-phase-3');

test('patient notifications page renders and displays unread notification', function (): void {
    ['patientUser' => $patientUser, 'therapist' => $therapist] = patientPaymentBadgeFixture();

    \App\Domains\Notifications\Models\Notification::query()->create([
        'from_user_id' => $therapist->id,
        'to_user_id' => $patientUser->id,
        'user_id' => $patientUser->id,
        'title' => 'E2e Patient Notice',
        'message' => 'Your upcoming appointment has been confirmed.',
        'body' => 'Your upcoming appointment has been confirmed.',
        'type' => 'appointment_scheduled',
        'status' => 'unread',
        'severity' => 'info',
    ]);

    $page = \Tests\Browser\Support\AuthBrowser::loginToDashboard($patientUser);
    $page->navigate(\Tests\Browser\Support\BrowserPath::fromUrl(\App\Filament\Patient\Pages\Notifications::getUrl(panel: 'patient')))
        ->assertSee('E2e Patient Notice');
})->group('e2e', 'e2e-phase-3');
