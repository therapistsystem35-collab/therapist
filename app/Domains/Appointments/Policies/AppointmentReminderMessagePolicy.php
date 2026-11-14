<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Policies;

use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Users\Models\User;

/**
 * The WhatsApp reminder log holds phone numbers and message text: the full log (viewAny, view) is
 * for admins only, read only. A physio therapist whose plan sends reminders may see their own
 * reminders (viewOwnLog), and only through the therapist read layer, which never carries
 * a phone number or the message text.
 */
final class AppointmentReminderMessagePolicy
{
    public function __construct(private readonly AppointmentReminderEligibility $reminderEligibility) {}

    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, AppointmentReminderMessage $message): bool
    {
        return $user->isAdmin();
    }

    public function viewOwnLog(User $user): bool
    {
        return $user->isPhysioTherapist()
            && $this->reminderEligibility->sendsReminders((int) $user->id);
    }
}
