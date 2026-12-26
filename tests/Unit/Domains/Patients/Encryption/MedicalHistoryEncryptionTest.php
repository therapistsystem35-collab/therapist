<?php

declare(strict_types=1);

use App\Domains\Patients\Models\MedicalHistory;

it('stores allergies encrypted in the database', function (): void {
    $plaintext = 'Penicillin';
    $record = MedicalHistory::factory()->allergy()->create(['allergies' => $plaintext]);

    expect($record->fresh()->allergies)->toBe($plaintext);

    assertRawColumnEncrypted('medical_history', (int) $record->id, 'allergies', $plaintext);
});

it('stores chronic_disease and notes encrypted in the database', function (): void {
    $values = [
        'chronic_disease' => 'Type 2 diabetes',
        'notes' => 'Managed with metformin.',
    ];

    $record = MedicalHistory::factory()->chronic()->create($values);
    $record = $record->fresh();

    foreach ($values as $field => $plaintext) {
        expect($record->{$field})->toBe($plaintext);
        assertRawColumnEncrypted('medical_history', (int) $record->id, $field, $plaintext);
    }
});
