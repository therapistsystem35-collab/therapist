<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A therapist's plan, or what their plan grants, changed. Fired by every plan write (admin
 * assign, admin edit, admin create, self-service demo payment, Whish checkout) and once per
 * therapist on the plan when an admin turns a plan's automation on or off. Also fired when an
 * admin edit or added days lift a hard lockout, since that gives the plan's features back. The
 * admin edit fires it once, after both the plan and the end date are saved. Not fired by expiry
 * or auto-grace: the plan does not change there and nothing is unlocked.
 *
 * Held until the surrounding transaction commits, and dropped when it rolls back. Appointments
 * re-arms or cancels the therapist's upcoming reminders.
 */
final readonly class TherapistPlanChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $therapistUserId,
    ) {}
}
