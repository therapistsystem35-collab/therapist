<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Interface\Services;

use App\Domains\PatientPortal\DTO\PatientPortalActivationContextData;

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
     * Save the confirmed phone, issue a B1 activation token, and send the SMS.
     * Rate-limited to 3 sends per patient user per hour.
     */
    public function sendActivationLink(int $patientId, string $phone, int $actorUserId): void;
}
