<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function subjectiveUrl(int $patientId): string
{
    return '/api/physio/patients/'.rawurlencode(EncryptedId::encode($patientId)).'/subjective';
}

it('rejects a guest and a non physio', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patient = makePatient((int) $therapist->id);

    $this->getJson(subjectiveUrl((int) $patient->id))->assertUnauthorized();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->getJson(subjectiveUrl((int) $patient->id))->assertForbidden();
});

it('hides another therapist patient and shows the owner the subjective page', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    $this->actingAs($other)->getJson(subjectiveUrl((int) $patient->id))->assertForbidden();

    $this->actingAs($owner)->getJson(subjectiveUrl((int) $patient->id))
        ->assertOk()
        ->assertJsonPath('profileForm.emergency_contact_name', (string) ($patient->emergency_contact_name ?? ''))
        ->assertJsonStructure([
            'patient_id', 'name', 'profileForm', 'links', 'editable',
            'phone_countries' => [['iso', 'dial', 'flag']],
            'nationalities' => [['iso', 'name', 'flag']],
        ]);
});

it('saves the clinical note and the emergency contact', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);

    $this->actingAs($owner)
        ->putJson(subjectiveUrl((int) $patient->id).'/clinical', [
            'profileForm' => ['profession' => 'Teacher', 'clinical_note' => 'First visit note'],
        ])
        ->assertOk()
        ->assertJsonPath('profileForm.profession', 'Teacher')
        ->assertJsonPath('profileForm.clinical_note', 'First visit note');

    $this->putJson(subjectiveUrl((int) $patient->id).'/overview', [
        'profileForm' => ['emergency_contact_name' => 'Nour Haddad'],
    ])
        ->assertOk()
        ->assertJsonPath('profileForm.emergency_contact_name', 'Nour Haddad')
        ->assertJsonPath('saved', true);

    expect($patient->fresh()->profession)->toBe('Teacher')
        ->and($patient->fresh()->emergency_contact_name)->toBe('Nour Haddad');
});

it('rejects an unknown educational level', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);

    $this->actingAs($owner)
        ->putJson(subjectiveUrl((int) $patient->id).'/clinical', [
            'profileForm' => ['educational_level' => 'Kindergarten'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['profileForm.educational_level']);
});
