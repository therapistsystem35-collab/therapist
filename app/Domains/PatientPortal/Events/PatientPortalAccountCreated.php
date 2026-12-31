<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Events;

use App\Domains\Users\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired after a brand-new patient user row is persisted and the
 * DB transaction has committed. The PatientPortal listener issues
 * an activation link and sends it via WhatsApp, on the queue.
 *
 * `patientId` and `hadPriorSend` let the listener write the "resent" audit
 * once the send has actually gone out (or been queued by the send budget).
 */
final class PatientPortalAccountCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly User $patientUser,
        public readonly ?int $actorUserId = null,
        public readonly ?int $patientId = null,
        public readonly bool $hadPriorSend = false,
    ) {}
}
