<?php

declare(strict_types=1);

namespace App\Core\Auth\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Jobs\Concerns\DefersWhatsAppSends;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\AccountLockedNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * The WhatsApp lockout notice is urgent: it runs on the whatsapp-otp queue, may use the budget's
 * reserve and bypasses the kill switch, like a login code. A deferred notice waits on that queue
 * for up to whatsapp.deferral_deadline_hours.
 */
final class DispatchAccountLockoutNotificationJob implements ShouldQueue
{
    use DefersWhatsAppSends;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public readonly int $userId,
        public readonly string $deliveryChannel,
        public readonly ?string $phone = null,
    ) {
        if ($deliveryChannel === 'whatsapp') {
            $this->onQueue(WhatsAppSendClass::Urgent->queue());
        }
    }

    public function handle(IMessageChannel $messageChannel, AuditLogService $auditLogService): void
    {
        /** @var User|null $user */
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        if ($this->whatsAppDeferralExpired()) {
            Log::info('Auth: deferred account lockout notice dropped after its deadline', ['user_id' => (int) $user->id]);
            $this->recordDroppedWhatsAppSend($this->whatsAppMessage($user, trim((string) ($this->phone ?? $user->phone ?? ''))));

            return;
        }

        try {
            if ($this->deliveryChannel === 'whatsapp') {
                $phone = trim((string) ($this->phone ?? $user->phone ?? ''));

                if ($phone === '') {
                    return;
                }

                $messageChannel->send($this->whatsAppMessage($user, $phone));
            } else {
                $user->notify(new AccountLockedNotification);
            }
        } catch (WhatsAppSendDeferred $deferred) {
            if (! $this->deferWhatsAppSend($deferred)) {
                $this->persistDeliveryFailure($deferred->getPrevious() ?? $deferred, $user);
            }

            return;
        } catch (MessageDeliveryException $exception) {
            $this->persistDeliveryFailure($exception, $user);

            return;
        } catch (\Throwable $exception) {
            $this->persistDeliveryFailure($exception, $user);

            return;
        }

        Log::debug('Auth: account lockout notification dispatched', [
            'user_id' => (int) $user->id,
            'channel' => $this->deliveryChannel,
        ]);

        $auditLogService->log(
            AuditAction::UserAccountLockoutNotified,
            $user,
            null,
            [],
            [
                'user_id' => (int) $user->id,
                'channel' => $this->deliveryChannel,
            ],
        );
    }

    private function whatsAppMessage(User $user, string $phone): MessageData
    {
        return new MessageData(
            to: $phone,
            body: 'We noticed repeated failed login attempts on your TheraLink account. For your protection, sign-in has been temporarily locked.',
            userId: (int) $user->id,
            template: new WhatsAppTemplateMessage(WhatsAppTemplate::AccountLocked),
            context: new MessageContext(MessageContext::USER, (int) $user->id),
        );
    }

    protected function freshWhatsAppSendCopy(): static
    {
        return new self($this->userId, $this->deliveryChannel, $this->phone);
    }

    private function persistDeliveryFailure(\Throwable $exception, User $user): void
    {
        Log::error('Auth: account lockout notification failed', [
            'user_id' => (int) $user->id,
            'channel' => $this->deliveryChannel,
            'exception' => $exception->getMessage(),
        ]);

        SystemErrorReporter::report('account.lockout_notification_failed', 'error', [
            'user_id' => (int) $user->id,
            'channel' => $this->deliveryChannel,
            'error' => $exception->getMessage(),
        ], $exception);
    }
}
