<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

/**
 * Encrypted patient/user columns that list/card hydrates must not select.
 *
 * @return list<string>
 */
function physioPatientListEncryptedPatientColumns(): array
{
    return [
        'family_tel',
        'diagnosis',
        'clinical_note',
        'note',
        'pmh',
        'family_history',
        'referral_medication',
        'sleep_pattern',
        'emergency_contact_name',
        'emergency_contact_relation',
        'insurance_provider',
        'insurance_holder_name',
        'insurance_phone',
    ];
}

it('listForTherapist hydrates without encrypted patient or user address columns', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $user = User::factory()->patient()->create([
        'address' => '12 Encrypted Street',
        'first_name' => 'List',
        'last_name' => 'Narrow',
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapist->user_id,
        'diagnosis' => 'Should not hydrate on list',
        'clinical_note' => 'Secret clinical note',
        'note' => 'Secret note',
    ]);

    $row = app(PhysioPatientListRepository::class)
        ->listForTherapist((int) $therapist->user_id)
        ->getCollection()
        ->firstWhere('id', $patient->id);

    expect($row)->not->toBeNull()
        ->and($row->id)->toBe($patient->id)
        ->and($row->user?->first_name)->toBe('List');

    foreach (physioPatientListEncryptedPatientColumns() as $column) {
        expect(array_key_exists($column, $row->getAttributes()))->toBeFalse();
    }

    expect(array_key_exists('address', $row->user->getAttributes()))->toBeFalse();
});

it('recentForTherapist hydrates without encrypted patient columns', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $patient = Patient::factory()->create([
        'therapist_id' => $therapist->user_id,
        'diagnosis' => 'Hidden on recent cards',
        'pmh' => 'Hidden PMH',
    ]);

    $row = app(PhysioPatientListRepository::class)
        ->recentForTherapist((int) $therapist->user_id)
        ->firstWhere('id', $patient->id);

    expect($row)->not->toBeNull();

    foreach (physioPatientListEncryptedPatientColumns() as $column) {
        expect(array_key_exists($column, $row->getAttributes()))->toBeFalse();
    }
});

it('listOwnedForPicker hydrates without encrypted patient columns', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $patient = Patient::factory()->create([
        'therapist_id' => $therapist->user_id,
        'diagnosis' => 'Hidden on picker',
        'insurance_provider' => 'Hidden insurer',
    ]);

    $row = app(PhysioPatientListRepository::class)
        ->listOwnedForPicker((int) $therapist->user_id)
        ->firstWhere('id', $patient->id);

    expect($row)->not->toBeNull();

    foreach (physioPatientListEncryptedPatientColumns() as $column) {
        expect(array_key_exists($column, $row->getAttributes()))->toBeFalse();
    }
});

it('searchForTherapist hydrates without encrypted patient columns', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $user = User::factory()->patient()->create([
        'first_name' => 'Searchable',
        'last_name' => 'NarrowSelect',
    ]);
    $patient = Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapist->user_id,
        'diagnosis' => 'Hidden on typeahead',
        'clinical_note' => 'Hidden note',
    ]);

    $row = app(PhysioPatientListRepository::class)
        ->searchForTherapist((int) $therapist->user_id, 'Searchable')
        ->firstWhere('id', $patient->id);

    expect($row)->not->toBeNull()
        ->and($row->user?->first_name)->toBe('Searchable');

    foreach (physioPatientListEncryptedPatientColumns() as $column) {
        expect(array_key_exists($column, $row->getAttributes()))->toBeFalse();
    }
});
