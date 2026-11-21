<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\DTO\WhatsAppSendReceipt;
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

    /**
     * @param  WhatsAppQueuedAudit|null  $sentAudit  written once a message the budget queued goes out
     * @param  WhatsAppSendReceipt|null  $receipt  says whether a true result was sent now or queued
     */
    public function execute(User $patient, ?WhatsAppQueuedAudit $sentAudit = null, ?WhatsAppSendReceipt $receipt = null): bool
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
            $sentAudit,
            $receipt,
        );
    }
}
