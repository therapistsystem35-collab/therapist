<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Policies;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Users\Models\User;

final class AppointmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function view(User $user, AppointmentSchedule $appointment): bool
    {
        return $this->owns($user, $appointment);
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function update(User $user, AppointmentSchedule $appointment): bool
    {
        return $this->owns($user, $appointment);
    }

    public function delete(User $user, AppointmentSchedule $appointment): bool
    {
        return $this->owns($user, $appointment);
    }

    private function owns(User $user, AppointmentSchedule $appointment): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        return (int) $appointment->therapist_id === (int) $user->id;
    }
}
