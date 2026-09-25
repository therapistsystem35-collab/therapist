<?php

declare(strict_types=1);

namespace App\Core\Auth\Jobs;

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\AccountLockedNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

final class DispatchAccountLockoutNotificationJob implements ShouldQueue
{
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
    }

    public function handle(IMessageChannel $messageChannel, IAuditLogService $auditLogService): void
    {
        /** @var User|null $user */
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        try {
            if ($this->deliveryChannel === 'whatsapp') {
                $phone = trim((string) ($this->phone ?? $user->phone ?? ''));

                if ($phone === '') {
                    return;
                }

                $messageChannel->send(new MessageData(
                    to: 'whatsapp:'.$phone,
                    body: 'We noticed repeated failed login attempts on your TheraLink account. For your protection, sign-in has been temporarily locked.',
                    variables: [],
                    contentSid: (string) config('services.twilio.whatsapp_account_locked_template'),
                ));
            } else {
                $user->notify(new AccountLockedNotification);
            }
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
            'user.account_lockout_notified',
            $user,
            null,
            [],
            [
                'user_id' => (int) $user->id,
                'channel' => $this->deliveryChannel,
            ],
        );
    }

    private function persistDeliveryFailure(\Throwable $exception, User $user): void
    {
        Log::error('Auth: account lockout notification failed', [
            'user_id' => (int) $user->id,
            'channel' => $this->deliveryChannel,
            'exception' => $exception->getMessage(),
        ]);

        if (! $this->logBullReceivesDefaultChannel()) {
            try {
                Log::channel('logbull')->error('account.lockout_notification_failed', [
                    'user_id' => (int) $user->id,
                    'channel' => $this->deliveryChannel,
                    'error' => $exception->getMessage(),
                ]);
            } catch (\Throwable) {
                // Logging must never mask the original delivery failure.
            }
        }
    }

    private function logBullReceivesDefaultChannel(): bool
    {
        if (config('logging.default') !== 'stack') {
            return false;
        }

        $channels = config('logging.channels.stack.channels', []);

        return in_array('logbull', $channels, true);
    }
}
