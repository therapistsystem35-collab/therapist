<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Policies\AppointmentPolicy;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

function appointmentPhysioUser(int $id): User
{
    $user = new User;
    $user->forceFill([
        'id' => $id,
        'role' => UserRole::Therapist,
    ]);
    $user->setRelation('therapistProfile', new TherapistProfile([
        'user_id' => $id,
        'type' => TherapistType::PhysicalTherapist,
    ]));

    return $user;
}

it('allows the owning physio to update and delete an appointment', function (): void {
    $owner = appointmentPhysioUser(10);
    $appointment = new AppointmentSchedule(['therapist_id' => 10]);
    $policy = new AppointmentPolicy;

    expect($policy->create($owner))->toBeTrue()
        ->and($policy->view($owner, $appointment))->toBeTrue()
        ->and($policy->update($owner, $appointment))->toBeTrue()
        ->and($policy->delete($owner, $appointment))->toBeTrue();
});

it('denies another physio from updating an appointment', function (): void {
    $intruder = appointmentPhysioUser(11);
    $appointment = new AppointmentSchedule(['therapist_id' => 10]);
    $policy = new AppointmentPolicy;

    expect($policy->update($intruder, $appointment))->toBeFalse()
        ->and($policy->delete($intruder, $appointment))->toBeFalse();
});
