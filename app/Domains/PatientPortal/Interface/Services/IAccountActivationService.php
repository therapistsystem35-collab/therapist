<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Interface\Services;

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
     * The user row whose phone receives the activation SMS (patient or first guardian).
     */
    public function resolveSmsPhoneUser(User $patientUser): ?User;

    public function lastActivationSentAt(User $patientUser): ?\Illuminate\Support\Carbon;

    public function inspectToken(string $plainToken): ActivationTokenStatus;
}
