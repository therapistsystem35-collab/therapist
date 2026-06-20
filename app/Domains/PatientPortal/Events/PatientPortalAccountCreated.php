<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Events;

use App\Domains\Users\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired after a brand-new patient user row is persisted and the
 * DB transaction has committed.  The plain-text temporary password
 * is carried here so the PatientPortal listener can include it in
 * the activation SMS body without re-generating a different value.
 *
 * The plain password is intentionally NOT stored anywhere — it lives
 * only in memory for the duration of this event dispatch.
 */
final class PatientPortalAccountCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly User $patientUser,
        public readonly string $plainPassword,
    ) {}
}
