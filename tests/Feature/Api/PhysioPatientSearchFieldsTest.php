<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

/**
 * Regression (79d90b113): the add-patient lookup sent first_name / last_name / date_of_birth while the search
 * read firstName / lastName / dob, so a search by name and birth date matched nobody and let a duplicate in.
 */
it('finds an existing patient by name and date of birth, without a phone', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $existing = makePatient((int) $other->id);
    $existing->user->forceFill(['first_name' => 'Rania', 'middle_name' => null, 'last_name' => 'Khoury', 'date_of_birth' => '1990-04-12'])->save();

    $this->actingAs($owner)
        ->postJson('/api/physio/patients/search', [
            'first_name' => 'Rania',
            'last_name' => 'Khoury',
            'date_of_birth' => '1990-04-12',
            'is_clinic_patient' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.state', 'results')
        ->assertJsonPath('data.too_many', false)
        ->assertJsonPath('data.results.0.full_name', 'Rania Khoury')
        ->assertJsonPath('data.results.0.dob', 'Apr 12, 1990')
        ->assertJsonPath('data.results.0.already_mine', false);
});
