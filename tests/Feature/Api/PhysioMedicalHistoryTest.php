<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('rejects a guest and another therapist from medical history', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $token = rawurlencode(EncryptedId::encode((int) $patient->id));

    $this->getJson('/api/physio/patients/'.$token.'/medical-history')->assertUnauthorized();

    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $this->actingAs($other)
        ->getJson('/api/physio/patients/'.$token.'/medical-history')
        ->assertForbidden();
});

it('adds and lists a chronic condition for the owning therapist', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $token = rawurlencode(EncryptedId::encode((int) $patient->id));

    $this->actingAs($owner)
        ->postJson('/api/physio/patients/'.$token.'/medical-history/chronic', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['form_chronic_disease']);

    $this->postJson('/api/physio/patients/'.$token.'/medical-history/chronic', [
        'form_chronic_disease' => 'Asthma',
        'form_chronic_notes' => 'Childhood',
    ])->assertOk()->assertJsonPath('chronic.0.name', 'Asthma');

    $listed = $this->getJson('/api/physio/patients/'.$token.'/medical-history')
        ->assertOk()
        ->assertJsonPath('chronic.0.notes', 'Childhood')
        ->json('chronic.0.id');

    expect(EncryptedId::decode((string) $listed))->toBe(
        (int) MedicalHistory::query()->where('user_id', $patient->user_id)->value('id'),
    );

    $this->putJson('/api/physio/patients/'.$token.'/medical-history/chronic/'.$listed, [
        'editForm_chronic_disease' => 'Asthma updated',
    ])->assertOk()->assertJsonPath('chronic.0.name', 'Asthma updated');
});
