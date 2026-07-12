<?php

declare(strict_types=1);

use App\Console\Commands\EncryptExistingPatientData;
use App\Domains\Patients\Models\MedicalHistory;
use Illuminate\Support\Facades\DB;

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

it('encrypts existing plaintext allergies without double-encrypting', function (): void {
    $record = MedicalHistory::factory()->allergy()->create();
    $recordId = (int) $record->id;
    $plaintext = 'Shellfish';

    DB::table('medical_history')->where('id', $recordId)->update(['allergies' => $plaintext]);

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    expect(MedicalHistory::query()->findOrFail($recordId)->allergies)->toBe($plaintext);
    assertRawColumnEncrypted('medical_history', $recordId, 'allergies', $plaintext);

    $alreadyEncryptedRaw = DB::table('medical_history')->where('id', $recordId)->value('allergies');

    $this->artisan(EncryptExistingPatientData::class)->assertSuccessful();

    expect(MedicalHistory::query()->findOrFail($recordId)->allergies)->toBe($plaintext)
        ->and(DB::table('medical_history')->where('id', $recordId)->value('allergies'))->toBe($alreadyEncryptedRaw);
});
