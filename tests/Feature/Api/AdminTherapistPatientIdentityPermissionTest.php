<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function identitySwitchTherapist(): TherapistProfile
{
    $user = User::factory()->therapist()->create();

    return TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
}

function identitySwitchUrl(TherapistProfile $profile): string
{
    return '/api/admin/therapists/'.EncryptedId::encode((int) $profile->id).'/patient-identity-permission';
}

it('rejects a guest and a therapist', function (): void {
    $profile = identitySwitchTherapist();

    $this->patchJson(identitySwitchUrl($profile), ['can_edit_patient_identity' => true])->assertUnauthorized();
    $this->actingAs($profile->user)->patchJson(identitySwitchUrl($profile), ['can_edit_patient_identity' => true])->assertForbidden();
});

it('turns the switch on and off, audits each change once, and shows it on the detail', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = identitySwitchTherapist();

    $this->actingAs($admin)->patchJson(identitySwitchUrl($profile), ['can_edit_patient_identity' => true])
        ->assertOk()
        ->assertJsonPath('data.can_edit_patient_identity', true);

    // The same value again changes nothing and writes no second audit row.
    $this->actingAs($admin)->patchJson(identitySwitchUrl($profile), ['can_edit_patient_identity' => true])->assertOk();

    expect((bool) $profile->fresh()->can_edit_patient_identity)->toBeTrue()
        ->and(AuditLog::query()->where('action', 'therapist.patient_identity_permission_updated')->count())->toBe(1);

    $this->actingAs($admin)->getJson('/api/admin/therapists/'.EncryptedId::encode((int) $profile->id))
        ->assertOk()
        ->assertJsonPath('data.can_edit_patient_identity', true);

    $this->actingAs($admin)->patchJson(identitySwitchUrl($profile), ['can_edit_patient_identity' => false])->assertOk();

    expect((bool) $profile->fresh()->can_edit_patient_identity)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'therapist.patient_identity_permission_updated')->count())->toBe(2);
});

it('refuses a missing or non-boolean value with a stable field name', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = identitySwitchTherapist();

    $this->actingAs($admin)->patchJson(identitySwitchUrl($profile), ['can_edit_patient_identity' => 'maybe'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['can_edit_patient_identity']);
});
