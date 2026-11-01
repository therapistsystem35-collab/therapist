<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppSendOutcome;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IQueueableMessageChannel;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

final class SendLoginReadyMessageAction
{
    /** Meta login_ready button 0: the path after https://theralink.cloud/ (fixed in the template). */
    public const string META_LOGIN_PATH = 'login';

    public function __construct(
        private readonly IQueueableMessageChannel $messageChannel,
        private readonly AuditLogService $auditLogService,
        private readonly AdminSettingService $adminSettingService,
    ) {}

    public function execute(User $user): void
    {
        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            return;
        }

        if (! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            $action = match ($user->role) {
                UserRole::Therapist => 'therapist.login_ready_message_skipped_whatsapp_disabled',
                UserRole::Patient => 'patient.login_ready_message_skipped_whatsapp_disabled',
                default => null,
            };

            if ($action !== null) {
                $this->auditLogService->log(
                    $action,
                    $user,
                    null,
                    [],
                    ['user_id' => (int) $user->id],
                );
            }

            return;
        }

        $loginUrl = rtrim((string) config('app.url'), '/').'/login';
        $sentAction = match ($user->role) {
            UserRole::Therapist => 'therapist.login_ready_message_sent',
            UserRole::Patient => 'patient.login_ready_message_sent',
            default => null,
        };

        try {
            $outcome = $this->messageChannel->sendOrQueue(new MessageData(
                to: $phone,
                body: '',
                variables: ['1' => $loginUrl],
                contentSid: (string) config('services.twilio.whatsapp_login_ready_template'),
                template: new WhatsAppTemplateMessage(WhatsAppTemplate::LoginReady, buttonParameters: [0 => self::META_LOGIN_PATH]),
                context: new MessageContext(MessageContext::USER, (int) $user->id),
            ), $sentAction !== null ? new WhatsAppQueuedAudit($sentAction, $user->getMorphClass(), (int) $user->id, null, ['user_id' => (int) $user->id]) : null);
        } catch (MessageDeliveryException $exception) {
            try {
                SystemErrorReporter::report('patient.login_ready_message_failed', 'error', [
                    'user_id' => (int) $user->id,
                    'error' => $exception->getMessage(),
                ], $exception);
            } catch (\Throwable) {
                // Logging must never mask the original delivery failure.
            }

            return;
        }

        $action = match ($user->role) {
            UserRole::Therapist => $outcome === WhatsAppSendOutcome::Queued ? 'therapist.login_ready_message_queued' : $sentAction,
            UserRole::Patient => $outcome === WhatsAppSendOutcome::Queued ? 'patient.login_ready_message_queued' : $sentAction,
            default => null,
        };

        if ($action === null) {
            return;
        }

        $this->auditLogService->log(
            $action,
            $user,
            null,
            [],
            ['user_id' => (int) $user->id],
        );
    }
}
