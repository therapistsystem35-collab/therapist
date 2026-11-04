<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Policies;

use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Users\Models\User;

/** The WhatsApp reminder log holds phone numbers and message text: admins only, read only. */
final class AppointmentReminderMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, AppointmentReminderMessage $message): bool
    {
        return $user->isAdmin();
    }
}
