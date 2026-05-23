<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\Medication\CreateMedicationData;
use App\Domains\Patients\Interface\Services\IMedicationService;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('medication_history table has end_date column', function () {
    expect(Schema::getColumnListing('medication_history'))->toContain('end_date');
});

it('end_date is nullable for ongoing medications', function () {
    $med = MedicationHistory::factory()->create(['end_date' => null]);
    expect($med->fresh()->end_date)->toBeNull();
});

it('stores and retrieves end_date correctly', function () {
    $med = MedicationHistory::factory()->create([
        'end_date' => '2026-12-31',
    ]);

    expect($med->fresh()->end_date->format('Y-m-d'))->toBe('2026-12-31');
});

it('stores end_date as plain date in the database, not encrypted', function () {
    $med = MedicationHistory::factory()->create(['end_date' => '2026-06-15']);

    $raw = DB::table('medication_history')->where('id', $med->id)->value('end_date');

    expect($raw)->toBe('2026-06-15');
    expect($raw)->not->toStartWith('eyJ');
});

it('medicationm_name remains encrypted after end_date addition', function () {
    $med = MedicationHistory::factory()->create(['medicationm_name' => 'Panadol']);

    $raw = DB::table('medication_history')->where('id', $med->id)->value('medicationm_name');

    expect($med->fresh()->medicationm_name)->toBe('Panadol');
    expect($raw)->toStartWith('eyJ');
});

it('can create medication with both start and end date', function () {
    $patient = Patient::factory()->create();

    $med = app(IMedicationService::class)->create(new CreateMedicationData(
        patientUserId: (int) $patient->user_id,
        medicationName: 'Ibuprofen',
        dosage: '400mg',
        frequency: 'once daily',
        startDate: '2026-01-01',
        endDate: '2026-06-01',
    ));

    expect($med->start_date->format('Y-m-d'))->toBe('2026-01-01')
        ->and($med->end_date->format('Y-m-d'))->toBe('2026-06-01');
});
