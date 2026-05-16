<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\Schema;

it('stores phone encrypted in the database', function () {
    $plaintext = '+96181995013';
    $patient = Patient::factory()->create(['phone' => $plaintext]);

    expect($patient->fresh()->phone)->toBe($plaintext);

    assertRawColumnEncrypted('patients', (int) $patient->id, 'phone', $plaintext);
});

it('stores address encrypted in the database', function () {
    $plaintext = 'Hamra Street, Beirut';
    $patient = Patient::factory()->create(['address' => $plaintext]);

    expect($patient->fresh()->address)->toBe($plaintext);

    assertRawColumnEncrypted('patients', (int) $patient->id, 'address', $plaintext);
});

it('stores family_tel encrypted in the database', function () {
    $plaintext = '+96176543210';
    $patient = Patient::factory()->create(['family_tel' => $plaintext]);

    expect($patient->fresh()->family_tel)->toBe($plaintext);

    assertRawColumnEncrypted('patients', (int) $patient->id, 'family_tel', $plaintext);
});

it('does not store age as a column — calculates it from date_of_birth', function () {
    $patient = Patient::factory()->create([
        'dob' => now()->subYears(26)->toDateString(),
    ]);

    $columns = Schema::getColumnListing('patients');

    expect($columns)->not->toContain('age')
        ->and($patient->age)->toBe(26);
});

it('returns null for missing optional fields — not empty string', function () {
    $patient = Patient::factory()->create(['profession' => null]);

    expect($patient->profession)->toBeNull();
});
