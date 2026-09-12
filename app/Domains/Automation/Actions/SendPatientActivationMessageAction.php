<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Users\Models\User;
use App\Core\ExceptionHandling\SystemErrorReporter;

final class SendPatientActivationMessageAction
{
    public function __construct(
        private readonly INotificationDispatcher $dispatcher,
        private readonly IAccountActivationService $activationService,
        private readonly IAdminSettingService $adminSettingService,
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
