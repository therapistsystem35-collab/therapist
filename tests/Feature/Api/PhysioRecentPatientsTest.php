<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function recentApiTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

it('rejects a guest and a patient', function (): void {
    $this->getJson('/api/physio/recent-patients')->assertUnauthorized();

    $patient = User::factory()->patient()->create();
    $this->actingAs($patient)->getJson('/api/physio/recent-patients')->assertForbidden();
});

it('lists the patients the therapist opened, newest first, with encrypted ids', function (): void {
    $therapist = recentApiTherapist();
    $first = makePatient((int) $therapist->id);
    $second = makePatient((int) $therapist->id);

    $this->actingAs($therapist)->getJson('/api/physio/recent-patients')->assertOk()->assertJsonCount(0, 'data');

    $this->actingAs($therapist)->getJson('/api/physio/patients/'.EncryptedId::encode((int) $first->id).'/profile')->assertOk();
    $this->actingAs($therapist)->getJson('/api/physio/patients/'.EncryptedId::encode((int) $second->id).'/profile')->assertOk();

    $response = $this->actingAs($therapist)->getJson('/api/physio/recent-patients')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['id', 'name', 'initials', 'file_no']]]);

    expect(EncryptedId::decode((string) $response->json('data.0.id')))->toBe((int) $second->id)
        ->and(EncryptedId::decode((string) $response->json('data.1.id')))->toBe((int) $first->id);
});

it('never records another therapist\'s patient', function (): void {
    $therapist = recentApiTherapist();
    $other = recentApiTherapist();
    $foreign = makePatient((int) $other->id);

    $this->actingAs($therapist)->getJson('/api/physio/patients/'.EncryptedId::encode((int) $foreign->id).'/profile')->assertForbidden();

    $this->actingAs($therapist)->getJson('/api/physio/recent-patients')->assertOk()->assertJsonCount(0, 'data');
});
