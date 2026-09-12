<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Interface\Services;

use App\Domains\PatientPortal\DTO\ActivationLinkData;
use App\Domains\PatientPortal\Enums\ActivationTokenStatus;
use App\Domains\Users\Models\User;

interface IAccountActivationService
{
    /**
     * Resolve which users row should receive the activation token for portal login.
     */
    public function resolveActivationTargetUser(User $patientUser): User;

    /**
     * Create a 48-hour activation token for the target user and return the full activation URL.
     */
    public function issueActivationUrl(User $patientUser): string;

    /**
     * Create a 48-hour activation token for the target user and return both the full URL and raw token.
     */
    public function issueActivationLinkData(User $patientUser): ActivationLinkData;

    /**
     * The user row whose phone receives the activation WhatsApp message (patient or first guardian).
     */
    public function resolveActivationPhoneUser(User $patientUser): ?User;

    public function lastActivationSentAt(User $patientUser): ?\Illuminate\Support\Carbon;

    public function inspectToken(string $plainToken): ActivationTokenStatus;

    /**
     * Validate E.164 activation phone input.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function validateActivationPhone(string $phone): void;

    /**
     * Persist the confirmed phone on the patient or guardian activation destination row.
     *
     * @throws \RuntimeException when no phone destination is available
     */
    public function recordActivationPhone(User $patientUser, string $phone): User;

    /**
     * Enforce activation send rate limits and record the attempt.
     *
     * @throws \App\Domains\Automation\Exceptions\ActivationRateLimitException
     */
    public function assertActivationSendAllowed(User $targetUser, ?int $actorUserId = null): void;

    /**
     * Release a previously claimed activation send slot (failed delivery retry path).
     */
    public function releaseActivationSendSlot(User $targetUser): void;

    public function markPortalEnabled(User $patientUser): void;

    public function hadPriorActivationSend(User $patientUser): bool;

    /**
     * True when the activation target has claimed the account or consumed a token.
     */
    public function hasCompletedActivation(User $patientUser): bool;

    /**
     * Delete unconsumed activation tokens for a user (e.g. guardian→patient phone handoff).
     */
    public function invalidatePendingActivationTokens(User $user): void;

    /**
     * Record phone, enable portal, and dispatch PatientPortalAccountCreated (WhatsApp listener).
     * No-ops when already activated or WhatsApp reminders are disabled.
     *
     * @throws \Illuminate\Validation\ValidationException
     * @throws \App\Domains\Automation\Exceptions\ActivationRateLimitException
     * @throws \RuntimeException when the patient has no linked user
     */
    public function sendPatientActivation(int $patientId, string $phone, int $actorUserId): void;

    public function expiryHours(): int;

    /**
     * Consume a valid activation token and set the user's password.
     *
     * @throws \App\Domains\PatientPortal\Exceptions\ActivationTokenInvalidException
     * @throws \App\Domains\PatientPortal\Exceptions\ActivationTokenConsumedException
     * @throws \App\Domains\PatientPortal\Exceptions\ActivationTokenExpiredException
     */
    public function activateAccountWithPassword(string $plainToken, string $password): User;
}
