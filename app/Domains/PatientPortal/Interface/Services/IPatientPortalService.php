<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Interface\Services;

use App\Domains\PatientPortal\DTO\PatientPortalActivationContextData;
use App\Domains\PatientPortal\Enums\PortalAccessBadge;

interface IPatientPortalService
{
    /**
     * Transition reports_access_status: pending → approved.
     * No-op if already approved or declined.
     * Aborts 403 when $userId is neither the patient's own user nor a linked guardian.
     */
    public function approveReportsAccess(int $patientId, int $userId): void;

    /**
     * Transition reports_access_status: pending → declined.
     * No-op if already approved or declined.
     * Aborts 403 when $userId is neither the patient's own user nor a linked guardian.
     */
    public function declineReportsAccess(int $patientId, int $userId): void;

    /**
     * Build profile-page activation section data for a patient record.
     */
    public function activationContext(int $patientId): PatientPortalActivationContextData;

    /**
     * Whether portal activation is complete for this patient (claimed account or consumed token).
     */
    public function hasCompletedActivation(int $patientId): bool;

    /**
     * Portal access badge for admin/physio UI — based on the patient user, not guardian proxy login.
     */
    public function resolvePortalAccessBadge(int $patientId): PortalAccessBadge;

    /**
     * Whether the WhatsApp activation target user (patient or guardian, per routing) has logged in.
     */
    public function activationTargetHasClaimedAccount(int $patientId): bool;

    /**
     * Save the confirmed phone, issue a B1 activation token, and send the WhatsApp message.
     * Rate-limited to 1 send per activation target user per hour.
     *
     * @return bool true when a message was dispatched, false when skipped (target already logged in)
     */
    public function sendActivationLink(int $patientId, string $phone, int $actorUserId): bool;

    /**
     * Flip not_applicable → pending for any claimed clinical user visible to this portal viewer.
     */
    public function promoteNotApplicableReportsAccessForPortalViewer(int $viewerUserId): void;

    /**
     * Re-open a declined reports-access request as pending (therapist-initiated).
     *
     * @return bool true when status moved to pending
     */
    public function resendReportsAccessRequest(int $patientId, int $therapistUserId): bool;
}
