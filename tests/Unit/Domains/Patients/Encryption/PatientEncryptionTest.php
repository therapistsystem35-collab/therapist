<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Schema;

it('stores address encrypted on users', function () {
    $plaintext = 'Hamra Street, Beirut';
    $user = User::factory()->patient()->create(['address' => $plaintext]);
    $patient = Patient::factory()->for($user)->create();

    expect($user->fresh()->address)->toBe($plaintext);

    assertRawColumnEncrypted('users', (int) $user->id, 'address', $plaintext);
});

it('stores family_tel encrypted in the database', function () {
    $plaintext = '+96176543210';
    $patient = Patient::factory()->create(['family_tel' => $plaintext]);

    expect($patient->fresh()->family_tel)->toBe($plaintext);

    assertRawColumnEncrypted('patients', (int) $patient->id, 'family_tel', $plaintext);
});

it('does not store age as a column — calculates it from date_of_birth', function () {
    $user = User::factory()->patient()->create([
        'date_of_birth' => now()->subYears(26)->toDateString(),
    ]);
    $patient = Patient::factory()->for($user)->create();

    $columns = Schema::getColumnListing('patients');

    expect($columns)->not->toContain('age')
        ->and($patient->age)->toBe(26);
});

it('returns null for missing optional fields — not empty string', function () {
    $patient = Patient::factory()->create(['profession' => null]);

    expect($patient->profession)->toBeNull();
});
