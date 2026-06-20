<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Services;

use App\Domains\Users\Models\User;

interface INotificationDispatcher
{
    /**
     * Send the portal-activation SMS to the patient (own phone) or their
     * first linked guardian (fallback). If no phone is available on either,
     * the failure is logged to system_errors but never thrown.
     */
    public function sendActivationSms(User $patient, string $plainTextPassword): void;
}
