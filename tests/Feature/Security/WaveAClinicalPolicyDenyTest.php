<?php

declare(strict_types=1);

/**
 * Feature deny coverage for Wave A Policies via Gate (no Livewire mount required).
 * Complements page IDOR tests that already exist for patients/appointments.
 */

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Gate;

function waveAPhysio(int $id): User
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

it('denies Gate update for another therapists injury session and appointment', function (): void {
    $owner = waveAPhysio(10);
    $intruder = waveAPhysio(11);

    $injury = new Injury(['therapist_id' => 10]);
    $session = new WorkoutSession(['therapist_id' => 10]);
    $appointment = new AppointmentSchedule(['therapist_id' => 10]);

    expect(Gate::forUser($owner)->allows('update', $injury))->toBeTrue()
        ->and(Gate::forUser($intruder)->denies('update', $injury))->toBeTrue()
        ->and(Gate::forUser($intruder)->denies('update', $session))->toBeTrue()
        ->and(Gate::forUser($intruder)->denies('update', $appointment))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $session))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $appointment))->toBeTrue();
});
