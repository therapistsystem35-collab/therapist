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
        ->assertJsonValidationErrors(['chronic_disease']);

    $created = $this->postJson('/api/physio/patients/'.$token.'/medical-history/chronic', [
        'chronic_disease' => 'Asthma',
        'chronic_notes' => 'Childhood',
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
        'chronic_disease' => 'Asthma updated',
    ])->assertOk()->assertJsonPath('data.updated', true);

    $this->getJson('/api/physio/patients/'.$token.'/medical-history')->assertJsonPath('data.chronic.0.name', 'Asthma updated');

    $this->putJson('/api/physio/patients/'.$token.'/medical-history/chronic/'.$listed, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['chronic_disease']);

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
        ->postJson('/api/physio/patients/'.$token.'/medical-history/chronic', ['chronic_disease' => 'Asthma'])
        ->assertForbidden();

    expect(MedicalHistory::query()->where('user_id', $patient->user_id)->count())->toBe(0);
});

it('adds, edits and deletes an allergy for the owning therapist', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $url = '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id)).'/medical-history';

    $this->actingAs($owner)
        ->postJson($url.'/allergy', ['allergy_since' => now()->addDay()->toDateString()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['allergies', 'allergy_since']);

    $created = $this->postJson($url.'/allergy', [
        'allergies' => '  Penicillin  ',
        'allergy_since' => '2020-03-01',
        'allergy_notes' => '',
    ])->assertCreated()->json('data.id');

    $listed = $this->getJson($url)
        ->assertOk()
        ->assertJsonCount(0, 'data.chronic')
        ->assertJsonCount(1, 'data.allergies')
        ->assertJsonPath('data.allergies.0.name', 'Penicillin')
        ->assertJsonPath('data.allergies.0.since', '2020-03-01')
        ->assertJsonPath('data.allergies.0.notes', null)
        ->json('data.allergies.0.id');

    expect(EncryptedId::decode((string) $listed))->toBe(EncryptedId::decode((string) $created));

    $this->putJson($url.'/allergy/'.$created, ['allergies' => 'Latex', 'allergy_notes' => 'Gloves'])
        ->assertOk()
        ->assertJsonPath('data.updated', true);

    $row = MedicalHistory::query()->where('user_id', $patient->user_id)->sole();
    expect($row->allergies)->toBe('Latex')
        ->and($row->notes)->toBe('Gloves')
        ->and($row->chronic_disease)->toBeNull();

    $this->deleteJson($url.'/allergy/'.$created)
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(MedicalHistory::query()->where('user_id', $patient->user_id)->count())->toBe(0);
});

it('does not edit a chronic condition through the allergy routes', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $url = '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id)).'/medical-history';

    $chronic = $this->actingAs($owner)
        ->postJson($url.'/chronic', ['chronic_disease' => 'Asthma'])
        ->assertCreated()
        ->json('data.id');

    $this->putJson($url.'/allergy/'.$chronic, ['allergies' => 'Latex'])->assertNotFound();
    $this->deleteJson($url.'/allergy/'.$chronic)->assertNotFound();

    expect(MedicalHistory::query()->where('user_id', $patient->user_id)->value('chronic_disease'))->toBe('Asthma');
});

it('refuses allergy writes to another therapist', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $url = '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id)).'/medical-history';
    $created = $this->actingAs($owner)->postJson($url.'/allergy', ['allergies' => 'Penicillin'])->assertCreated()->json('data.id');

    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    $this->actingAs($other)->postJson($url.'/allergy', ['allergies' => 'Latex'])->assertForbidden();
    $this->actingAs($other)->putJson($url.'/allergy/'.$created, ['allergies' => 'Latex'])->assertForbidden();
    $this->actingAs($other)->deleteJson($url.'/allergy/'.$created)->assertForbidden();

    expect(MedicalHistory::query()->where('user_id', $patient->user_id)->value('allergies'))->toBe('Penicillin');
});
