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

    $created = $this->postJson('/api/physio/patients/'.$token.'/medical-history/chronic', [
        'form_chronic_disease' => 'Asthma',
        'form_chronic_notes' => 'Childhood',
    ])->assertCreated()->json('data.id');

    $listed = $this->getJson('/api/physio/patients/'.$token.'/medical-history')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'name', 'sleep_pattern', 'categories', 'rehab', 'surgical', 'medications', 'documents',
            'chronic' => [['id', 'name', 'since', 'since_label', 'notes']],
            'allergies',
        ]])
        ->assertJsonPath('data.chronic.0.name', 'Asthma')
        ->assertJsonPath('data.chronic.0.notes', 'Childhood')
        ->json('data.chronic.0.id');

    expect(EncryptedId::decode((string) $listed))->toBe(EncryptedId::decode((string) $created));

    expect(EncryptedId::decode((string) $listed))->toBe(
        (int) MedicalHistory::query()->where('user_id', $patient->user_id)->value('id'),
    );

    $this->putJson('/api/physio/patients/'.$token.'/medical-history/chronic/'.$listed, [
        'editForm_chronic_disease' => 'Asthma updated',
    ])->assertOk()->assertJsonPath('data.updated', true);

    $this->getJson('/api/physio/patients/'.$token.'/medical-history')->assertJsonPath('data.chronic.0.name', 'Asthma updated');

    $this->putJson('/api/physio/patients/'.$token.'/medical-history/chronic/'.$listed, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['editForm_chronic_disease']);

    $this->deleteJson('/api/physio/patients/'.$token.'/medical-history/chronic/'.$listed)
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(MedicalHistory::query()->where('user_id', $patient->user_id)->count())->toBe(0);
});

it('refuses medical history writes to another therapist', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $token = rawurlencode(EncryptedId::encode((int) $patient->id));
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    $this->actingAs($other)
        ->postJson('/api/physio/patients/'.$token.'/medical-history/chronic', ['form_chronic_disease' => 'Asthma'])
        ->assertForbidden();

    expect(MedicalHistory::query()->where('user_id', $patient->user_id)->count())->toBe(0);
});
