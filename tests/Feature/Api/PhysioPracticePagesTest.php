<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('rejects a guest and a patient from the physio dashboard', function (): void {
    $this->getJson('/api/physio/dashboard')->assertUnauthorized();

    $patient = User::factory()->patient()->create();
    $this->actingAs($patient)->getJson('/api/physio/dashboard')->assertForbidden();
});

it('shows the therapist dashboard without another therapist patients', function (): void {
    $owner = User::factory()->therapist()->create(['last_name' => 'Haddad']);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);

    AppointmentSchedule::factory()->create([
        'therapist_id' => $owner->id,
        'patient_id' => $patient->id,
        'guest_patient_name' => null,
        'injury_id' => null,
        'date' => now()->toDateString(),
        'time' => '23:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => 'followup',
        'location_type' => 'private',
        'therapist_location_id' => null,
        'status' => 'scheduled',
    ]);

    $listed = $this->actingAs($owner)->getJson('/api/physio/dashboard')
        ->assertOk()
        ->assertJsonPath('greeting', 'Welcome back, Dr. Haddad')
        ->assertJsonPath('schedule.rows.0.name', trim($patient->user->first_name.' '.$patient->user->last_name))
        ->json('recent_patients.rows.0.id');

    expect(EncryptedId::decode((string) $listed))->toBe((int) $patient->id);
});

it('hides the owner schedule from another therapist', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    $this->actingAs($other)->getJson('/api/physio/dashboard')
        ->assertOk()
        ->assertJsonPath('recent_patients.rows', [])
        ->assertJsonMissing(['name' => $patient->fullName()]);
});

it('lists income for the owner and rejects a bad period or currency', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $category = TransactionCategory::query()->create([
        'therapist_id' => $owner->id,
        'type' => 'expense',
        'name' => 'Rent',
    ]);
    Transaction::factory()->expense()->create([
        'therapist_id' => $owner->id,
        'transaction_category_id' => $category->id,
        'description' => 'Clinic rent F15',
        'amount' => '40.00',
        'transaction_date' => now()->toDateString(),
    ]);

    $this->actingAs($owner)->getJson('/api/physio/income-statement?period=daily')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['period']);

    $this->getJson('/api/physio/income-statement?dateFrom=2026-01-01')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['dateFrom']);

    $listed = $this->getJson('/api/physio/income-statement?period=monthly')
        ->assertOk()
        ->assertJsonPath('transactions.rows.0.description', 'Clinic rent F15')
        ->json('transactions.rows.0.id');

    expect(EncryptedId::decode((string) $listed))->toBe(
        (int) Transaction::query()->where('description', 'Clinic rent F15')->value('id'),
    );

    $this->putJson('/api/physio/income-statement/currency', ['currency' => 'EUR'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['currency']);

    $this->putJson('/api/physio/income-statement/currency', ['currency' => 'LBP'])
        ->assertOk()
        ->assertJsonPath('currency', 'LBP');

    expect($owner->therapistProfile->fresh()->currency)->toBe('LBP');

    $this->postJson('/api/physio/ui-prefs/period', ['period' => 'weekly'])
        ->assertOk()
        ->assertJsonPath('period', 'weekly');
});

it('does not show another therapist income rows', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $category = TransactionCategory::query()->create([
        'therapist_id' => $owner->id,
        'type' => 'expense',
        'name' => 'Rent',
    ]);
    Transaction::factory()->expense()->create([
        'therapist_id' => $owner->id,
        'transaction_category_id' => $category->id,
        'description' => 'Clinic rent F15',
        'amount' => '40.00',
        'transaction_date' => now()->toDateString(),
    ]);
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    $this->actingAs($other)->getJson('/api/physio/income-statement')
        ->assertOk()
        ->assertJsonPath('transactions.rows', [])
        ->assertJsonMissing(['description' => 'Clinic rent F15']);
});

it('returns the analysis bag and rejects an incomplete date range', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);

    $this->getJson('/api/physio/analysis')->assertUnauthorized();

    $this->actingAs($owner)->getJson('/api/physio/analysis?dateFrom=2026-11-01')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['dateFrom']);

    $this->getJson('/api/physio/analysis?period=monthly')
        ->assertOk()
        ->assertJsonStructure([
            'period',
            'access',
            'exports_enabled',
            'dashboard' => ['statCards', 'keyInsight'],
            'charts' => ['appointmentsByStatus', 'locked'],
        ]);
});
