<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

/**
 * @return array{0: User, 1: string}
 */
function guardianRouteSetUp(): array
{
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);

    return [$owner, '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id)).'/guardians'];
}

it('lists each guardian with the stored phone and the phone grouped for reading', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $mother = User::factory()->create(['first_name' => 'Rana', 'middle_name' => null, 'last_name' => 'Khoury', 'phone' => '+96171111333']);
    $father = User::factory()->create(['first_name' => 'Ziad', 'last_name' => 'Khoury', 'phone' => '+96170222444']);
    GuardianPatient::query()->create(['guardian_user_id' => $mother->id, 'patient_id' => $patient->id, 'relationship' => 'mother']);
    GuardianPatient::query()->create(['guardian_user_id' => $father->id, 'patient_id' => $patient->id, 'relationship' => 'father']);

    $this->actingAs($owner)
        ->getJson('/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id)).'/guardians')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Rana Khoury')
        ->assertJsonPath('data.0.phone', '+96171111333')
        ->assertJsonPath('data.0.phone_display', '+961 71 111 333')
        ->assertJsonPath('data.0.relationship', 'mother')
        ->assertJsonPath('data.1.phone_display', '+961 70 222 444')
        ->assertJsonStructure(['phone_countries' => [['iso', 'dial']]]);
});

it('checks the guardian phone with the shared panel rule: Lebanon needs 7 or 8 digits after +961', function (): void {
    [$owner, $url] = guardianRouteSetUp();
    $fields = ['first_name' => 'Rana', 'last_name' => 'Khoury', 'relationship' => 'mother'];

    $this->actingAs($owner)->postJson($url, [...$fields, 'phone' => '+961711113'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    $this->actingAs($owner)->postJson($url, [...$fields, 'phone' => '+9617111133344'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    $this->actingAs($owner)->postJson($url, [...$fields, 'phone' => '+96171111333'])->assertOk();

    expect(GuardianPatient::query()->active()->count())->toBe(1);
});

it('lets the therapist fix a guardian name, number and relationship', function (): void {
    [$owner, $url] = guardianRouteSetUp();
    $this->actingAs($owner)->postJson($url, ['first_name' => 'Rnaa', 'last_name' => 'Khory', 'phone' => '+96171111333', 'relationship' => 'father'])->assertOk();
    $link = GuardianPatient::query()->active()->sole();

    $this->actingAs($owner)->putJson($url.'/'.rawurlencode(EncryptedId::encode((int) $link->id)), [
        'first_name' => 'Rana', 'last_name' => 'Khoury', 'phone' => '+96171111334', 'relationship' => 'mother',
    ])->assertOk();

    $link->refresh();
    expect($link->relationship)->toBe('mother')
        ->and($link->guardianUser->only(['first_name', 'last_name', 'phone']))->toBe(['first_name' => 'Rana', 'last_name' => 'Khoury', 'phone' => '+96171111334']);
});

it('refuses a guardian edit to a number of another account, a short number, or on another therapist patient', function (): void {
    [$owner, $url] = guardianRouteSetUp();
    $this->actingAs($owner)->postJson($url, ['first_name' => 'Rana', 'last_name' => 'Khoury', 'phone' => '+96171111333', 'relationship' => 'mother'])->assertOk();
    $link = GuardianPatient::query()->active()->sole();
    $linkUrl = $url.'/'.rawurlencode(EncryptedId::encode((int) $link->id));
    User::factory()->create(['phone' => '+96170999888']);
    $fields = ['first_name' => 'Rana', 'last_name' => 'Khoury', 'relationship' => 'mother'];

    $this->actingAs($owner)->putJson($linkUrl, [...$fields, 'phone' => '+96170999888'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    $this->actingAs($owner)->putJson($linkUrl, [...$fields, 'phone' => '+961711'])->assertUnprocessable()->assertJsonValidationErrors('phone');

    [$other] = guardianRouteSetUp();
    expect($this->actingAs($other)->putJson($linkUrl, [...$fields, 'phone' => '+96171111335'])->status())->toBeIn([403, 404]);
    expect($link->guardianUser->fresh()->phone)->toBe('+96171111333');
});

it('links a new guardian once and audits the link, and refuses the patient own number', function (): void {
    [$owner, $url] = guardianRouteSetUp();
    $fields = ['first_name' => 'Rana', 'last_name' => 'Khoury', 'phone' => '+96171111333', 'relationship' => 'mother'];

    $this->actingAs($owner)->postJson($url, $fields)->assertOk()->assertJsonPath('data.saved', true);
    $this->actingAs($owner)->postJson($url, $fields)->assertOk();

    $link = GuardianPatient::query()->active()->sole();
    $audits = AuditLog::query()->where('action', 'patient.guardian_linked')->get();
    expect($audits)->toHaveCount(1)
        ->and($audits->sole()->entity_id)->toBe((int) $link->patient_id)
        ->and($audits->sole()->user_id)->toBe((int) $owner->id)
        ->and($audits->sole()->new_values)->toMatchArray([
            'patient_id' => (int) $link->patient_id,
            'guardian_user_id' => (int) $link->guardian_user_id,
            'relationship' => 'mother',
            'guardian_was_existing' => false,
        ]);

    $ownPhone = (string) Patient::query()->findOrFail($link->patient_id)->user->phone;
    $patientUser = Patient::query()->findOrFail($link->patient_id)->user;
    $this->actingAs($owner)
        ->postJson($url, ['first_name' => $patientUser->first_name, 'last_name' => $patientUser->last_name, 'phone' => $ownPhone, 'relationship' => 'father'])
        ->assertUnprocessable();
    expect(GuardianPatient::query()->active()->count())->toBe(1);
});

it('asks before linking a number that belongs to someone with another name', function (): void {
    [$owner, $url] = guardianRouteSetUp();
    User::factory()->patient()->create(['first_name' => 'Ziad', 'last_name' => 'Haddad', 'phone' => '+96170222444']);
    $fields = ['first_name' => 'Rana', 'last_name' => 'Khoury', 'phone' => '+96170222444', 'relationship' => 'mother'];

    $this->actingAs($owner)->postJson($url, $fields)->assertUnprocessable()->assertJsonValidationErrors('confirmed');
    $this->actingAs($owner)->postJson($url, [...$fields, 'confirmed' => true])->assertOk();

    expect(AuditLog::query()->where('action', 'patient.guardian_linked')->sole()->new_values['guardian_was_existing'])->toBeTrue();
});

it('removes a guardian by revoking the link, keeps the row, and audits it', function (): void {
    [$owner, $url] = guardianRouteSetUp();
    $this->actingAs($owner)->postJson($url, ['first_name' => 'Rana', 'last_name' => 'Khoury', 'phone' => '+96171111333', 'relationship' => 'mother'])->assertOk();
    $link = GuardianPatient::query()->active()->sole();
    $linkUrl = $url.'/'.rawurlencode(EncryptedId::encode((int) $link->id));

    [$other] = guardianRouteSetUp();
    expect($this->actingAs($other)->deleteJson($linkUrl)->status())->toBeIn([403, 404]);
    expect($link->fresh()->isRevoked())->toBeFalse();

    $this->actingAs($owner)->deleteJson($linkUrl)->assertOk()->assertJsonPath('data.removed', true);

    $link->refresh();
    $audit = AuditLog::query()->where('action', 'patient.guardian_relationship_removed')->sole();
    expect($link->isRevoked())->toBeTrue()
        ->and($link->revocation_reason)->toBe('removed_by_therapist')
        ->and((int) $link->revoked_by_user_id)->toBe((int) $owner->id)
        ->and(GuardianPatient::query()->active()->count())->toBe(0)
        ->and($audit->entity_id)->toBe((int) $link->patient_id)
        ->and($audit->old_values)->toBe(['guardian_user_id' => (int) $link->guardian_user_id, 'patient_id' => (int) $link->patient_id, 'relationship' => 'mother'])
        ->and($audit->new_values)->toBeNull();

    $this->actingAs($owner)->deleteJson($linkUrl)->assertNotFound();
});
