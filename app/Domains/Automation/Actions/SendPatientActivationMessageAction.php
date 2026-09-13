<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Automation\Services\NotificationDispatcher;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;

final class SendPatientActivationMessageAction
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly AccountActivationService $activationService,
        private readonly AdminSettingService $adminSettingService,
    ) {}

    public function execute(User $patient): bool
    {
        if (! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            try {
                SystemErrorReporter::report('notification.skipped_whatsapp_reminders_disabled', 'warning', [
                    'user_id' => (int) $patient->id,
                    'url' => request()?->fullUrl(),
                ]);
            } catch (\Throwable) {
                // Logging must never throw.
            }

            return false;
        }

        $activationLink = $this->activationService->issueActivationLinkData($patient);

        return $this->dispatcher->sendActivationMessage(
            $patient,
            $activationLink->url,
            $activationLink->token,
        );
    }
}
