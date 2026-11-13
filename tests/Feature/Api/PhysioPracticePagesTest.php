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
        ->assertJsonStructure(['data' => [
            'greeting',
            'stats' => ['today', 'remaining_week', 'open_cases'],
            'schedule' => ['has_more', 'next', 'done_for_today', 'rows' => [['id', 'time', 'name', 'type_label', 'status', 'status_label']]],
            'follow_ups',
            'recent_patients' => ['has_more', 'rows' => [['id', 'name', 'initials']]],
        ]])
        ->assertJsonPath('data.greeting', 'Welcome back, Dr. Haddad')
        ->assertJsonPath('data.schedule.rows.0.name', trim($patient->user->first_name.' '.$patient->user->last_name))
        ->json('data.recent_patients.rows.0.id');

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
        ->assertJsonPath('data.recent_patients.rows', [])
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
        ->assertJsonStructure(['data' => [
            'period',
            'date_from',
            'date_to',
            'period_label',
            'currency',
            'symbol',
            'lbp_rate',
            'statement' => ['totalRevenue', 'totalExpenses', 'netProfit', 'marginPercent', 'expenseBreakdown', 'series', 'revenue', 'expenses', 'profit'],
            'transactions' => ['total', 'meta' => ['per_page', 'next_cursor', 'prev_cursor', 'has_more'], 'rows' => [['id', 'type', 'description', 'category', 'category_id', 'date', 'transaction_date', 'amount', 'amount_input']]],
        ]])
        ->assertJsonPath('data.transactions.rows.0.description', 'Clinic rent F15')
        ->json('data.transactions.rows.0.id');

    expect(EncryptedId::decode((string) $listed))->toBe(
        (int) Transaction::query()->where('description', 'Clinic rent F15')->value('id'),
    );

    $created = $this->postJson('/api/physio/income-statement/transactions', [
        'type' => 'expense',
        'transaction_category_id' => EncryptedId::encode((int) $category->id),
        'description' => 'Utilities F15',
        'amount' => '25.50',
        'transaction_date' => now()->toDateString(),
    ])
        ->assertCreated()
        ->json('data.id');

    expect(Transaction::query()->where('description', 'Utilities F15')->exists())->toBeTrue();

    $this->putJson('/api/physio/income-statement/transactions/'.$created, [
        'type' => 'expense',
        'transaction_category_id' => EncryptedId::encode((int) $category->id),
        'description' => 'Utilities F15 updated',
        'amount' => '30',
        'transaction_date' => now()->toDateString(),
    ])
        ->assertOk()
        ->assertJsonPath('data.updated', true);

    expect(Transaction::query()->where('description', 'Utilities F15 updated')->value('amount'))->toBe('30.00');

    $this->deleteJson('/api/physio/income-statement/transactions/'.$created)
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(Transaction::query()->where('description', 'Utilities F15 updated')->exists())->toBeFalse();

    $this->postJson('/api/physio/income-statement/transactions', [
        'type' => 'expense',
        'transaction_category_id' => EncryptedId::encode((int) $category->id),
        'description' => 'Bad amount',
        'amount' => '0',
        'transaction_date' => now()->toDateString(),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount']);

    $this->putJson('/api/physio/income-statement/currency', ['currency' => 'EUR'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['currency']);

    $this->putJson('/api/physio/income-statement/currency', ['currency' => 'LBP'])
        ->assertOk()
        ->assertJsonStructure(['data' => ['currency', 'symbol']])
        ->assertJsonPath('data.currency', 'LBP');

    expect($owner->therapistProfile->fresh()->currency)->toBe('LBP');

    $this->postJson('/api/physio/ui-prefs/period', ['period' => 'weekly'])
        ->assertOk()
        ->assertJsonPath('data.period', 'weekly');

    $this->postJson('/api/physio/ui-prefs/period', ['period' => 'daily'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['period']);
});

it('does not show another therapist income rows', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $category = TransactionCategory::query()->create([
        'therapist_id' => $owner->id,
        'type' => 'expense',
        'name' => 'Rent',
    ]);
    $row = Transaction::factory()->expense()->create([
        'therapist_id' => $owner->id,
        'transaction_category_id' => $category->id,
        'description' => 'Clinic rent F15',
        'amount' => '40.00',
        'transaction_date' => now()->toDateString(),
    ]);
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $encrypted = EncryptedId::encode((int) $row->id);

    $this->actingAs($other)->getJson('/api/physio/income-statement')
        ->assertOk()
        ->assertJsonPath('data.transactions.rows', [])
        ->assertJsonMissing(['description' => 'Clinic rent F15']);

    $this->putJson('/api/physio/income-statement/transactions/'.$encrypted, [
        'type' => 'expense',
        'transaction_category_id' => EncryptedId::encode((int) $category->id),
        'description' => 'Hacked',
        'amount' => '1',
        'transaction_date' => now()->toDateString(),
    ])->assertForbidden();

    $this->deleteJson('/api/physio/income-statement/transactions/'.$encrypted)->assertForbidden();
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
        ->assertJsonStructure(['data' => [
            'period',
            'access',
            'exports_enabled',
            'exports_upgrade_plan',
            'dashboard' => ['statCards', 'keyInsight'],
            'charts' => ['appointmentActivity', 'appointmentsByStatus', 'locked'],
        ]]);
});

it('rejects a patient from the income statement and the analysis', function (): void {
    $patient = User::factory()->patient()->create();

    $this->actingAs($patient)->getJson('/api/physio/income-statement')->assertForbidden();
    $this->putJson('/api/physio/income-statement/currency', ['currency' => 'USD'])->assertForbidden();
    $this->getJson('/api/physio/analysis')->assertForbidden();
});
