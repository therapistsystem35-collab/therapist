<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Services\FeatureAccessService;

/**
 * Will this therapist's appointments get a WhatsApp reminder?
 *
 * The one place that answers it. The booking form asks this — not the plan's
 * automation flag directly — because a clinic appointment's reminder carries
 * the clinic's address and map link, so a clinic location is required exactly
 * when a reminder will be sent. The reminder pipeline asks the same question
 * before arming a reminder, so the two can never disagree.
 *
 * The therapist-level answer is the plan's automation grant. The patient-level
 * answer is the patient's own opt-out, kept on the therapist-patient row.
 */
final class AppointmentReminderEligibility
{
    public function __construct(
        private readonly FeatureAccessService $featureAccessService,
    ) {}

    public function sendsReminders(int $therapistUserId): bool
    {
        return $therapistUserId > 0
            && $this->featureAccessService->hasAutomation($therapistUserId);
    }

    /**
     * False only when the patient (or the therapist, or a guardian) turned
     * appointment reminders off for this therapist-patient relationship.
     */
    public function patientAcceptsReminders(int $patientId): bool
    {
        $enabled = Patient::query()
            ->whereKey($patientId)
            ->value('appointment_reminders_enabled');

        return $enabled === null || (bool) $enabled;
    }
}
