<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Interface\Services;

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
     * Stamp portal_enabled_at on the patient's user row to mark that the admin
     * has initiated portal setup. Idempotent: no-op if already activated.
     * Aborts 403 if $adminUserId is not an admin.
     */
    public function enablePortalAccess(int $patientId, int $adminUserId): void;

    /**
     * Generate a fresh temporary password, re-stamp portal_enabled_at, and
     * re-send the activation SMS. Rate-limited to 3 attempts per patient per hour.
     * Aborts 403 if $adminUserId is not an admin.
     * Throws ActivationRateLimitException when the rate limit is exceeded.
     */
    public function resendActivation(int $patientId, int $adminUserId): void;
}
