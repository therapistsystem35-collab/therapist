<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

final class SendLoginReadyMessageAction
{
    public function __construct(
        private readonly IMessageChannel $messageChannel,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(User $user): void
    {
        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            return;
        }

        $loginUrl = rtrim((string) config('app.url'), '/').'/login';

        try {
            $this->messageChannel->send(new MessageData(
                to: $phone,
                body: '',
                variables: ['1' => $loginUrl],
                contentSid: (string) config('services.twilio.whatsapp_login_ready_template'),
            ));
        } catch (MessageDeliveryException $exception) {
            try {
                SystemError::create([
                    'message_stack_trace' => json_encode([
                        'action' => 'login_ready_message',
                        'user_id' => (int) $user->id,
                        'error' => $exception->getMessage(),
                    ], JSON_THROW_ON_ERROR)."\n".$exception->getTraceAsString(),
                    'url' => request()?->fullUrl(),
                    'user_id' => auth()->id(),
                ]);
            } catch (\Throwable) {
                // Logging must never mask the original delivery failure.
            }

            return;
        }

        $action = match ($user->role) {
            UserRole::Therapist => 'therapist.login_ready_message_sent',
            UserRole::Patient => 'patient.login_ready_message_sent',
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
