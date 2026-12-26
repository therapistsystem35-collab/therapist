<?php

declare(strict_types=1);

namespace App\Core\Auth\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Jobs\Concerns\DefersWhatsAppSends;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Encrypted: the payload carries the plain code, so it may not sit readable in the jobs or
 * failed_jobs tables. A delivery error has the code removed before it is logged or audited.
 *
 * The WhatsApp code is urgent: it runs on the whatsapp-otp queue and may use the budget's reserve.
 * A deferred code waits on that queue and stops once it has expired or a newer code replaced it.
 */
final class DispatchPasswordResetOtpJob implements ShouldBeEncrypted, ShouldQueue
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
        public readonly string $plainOtp,
        public readonly string $channel,
        public readonly ?string $phone = null,
    ) {
        if ($channel === 'whatsapp') {
            $this->onQueue(WhatsAppSendClass::Urgent->queue());
        }
    }

    public function handle(IMessageChannel $channel, AuditLogService $auditLogService): void
    {
        /** @var User|null $user */
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        if ($this->wasDeferred() && ! $this->codeStillValid($user)) {
            Log::info('OTP: deferred code dropped, expired or replaced', ['user_id' => (int) $user->id]);

            if ($this->channel === 'whatsapp') {
                $this->recordDroppedWhatsAppSend($this->whatsAppMessage($user, trim((string) ($this->phone ?? $user->phone ?? ''))));
            }

            return;
        }

        $rateLimitKey = 'password-reset-otp:'.$user->id;

        try {
            if ($this->channel === 'whatsapp') {
                $phone = trim((string) ($this->phone ?? $user->phone ?? ''));

                if ($phone === '') {
                    return;
                }

                $channel->send($this->whatsAppMessage($user, $phone));
            } else {
                $user->notify(new ResetPasswordNotification($this->plainOtp));
            }
        } catch (WhatsAppSendDeferred $deferred) {
            if ($this->deferWhatsAppSend($deferred)) {
                return;
            }

            $previous = $deferred->getPrevious();
            $this->recordDeliveryFailure(
                $user,
                $previous instanceof MessageDeliveryException ? $previous : new MessageDeliveryException($deferred->getMessage(), 0, $deferred),
                $auditLogService,
                $rateLimitKey,
            );

            return;
        } catch (MessageDeliveryException $exception) {
            $this->recordDeliveryFailure($user, $exception, $auditLogService, $rateLimitKey);

            return;
        }

        Log::debug('OTP: code generated and dispatched', [
            'user_id' => (int) $user->id,
            'masked_contact' => LogRedactor::maskContact((string) ($user->phone ?? $user->email)),
            'channel' => $this->channel,
        ]);

        $auditLogService->log(
            AuditAction::PasswordRecoveryOtpSent,
            $user,
            null,
            [],
            [
                'user_id' => (int) $user->id,
                'channel' => $this->channel,
            ],
        );
    }

    private function whatsAppMessage(User $user, string $phone): MessageData
    {
        return new MessageData(
            to: $phone,
            body: '',
            userId: (int) $user->id,
            // verification_code is approved in English only.
            template: WhatsAppTemplateMessage::verificationCode($this->plainOtp),
            context: new MessageContext(MessageContext::USER, (int) $user->id),
        );
    }

    protected function freshWhatsAppSendCopy(): static
    {
        return new self($this->userId, $this->plainOtp, $this->channel, $this->phone);
    }

    /**
     * A deferred code is sent only while it is still the user's current, unexpired code.
     */
    private function codeStillValid(User $user): bool
    {
        $hash = (string) ($user->otp_code ?? '');
        $expiresAt = $user->otp_expires_at;

        return $hash !== ''
            && $expiresAt !== null
            && now()->lt($expiresAt)
            && Hash::check($this->plainOtp, $hash);
    }

    private function recordDeliveryFailure(User $user, MessageDeliveryException $exception, AuditLogService $auditLogService, string $rateLimitKey): void
    {
        RateLimiter::clear($rateLimitKey);
        $error = WhatsAppParameterRedactor::redact($exception->getMessage(), [$this->plainOtp]);

        $user->forceFill([
            'otp_code' => null,
            'otp_expires_at' => null,
            'otp_attempts' => 0,
        ])->save();

        Log::error('OTP: delivery failed', [
            'user_id' => (int) $user->id,
            'masked_contact' => LogRedactor::maskContact((string) ($user->phone ?? $user->email)),
            'channel' => $this->channel,
            'exception' => $error,
        ]);

        Log::error('PasswordReset: reset failed', [
            'user_id' => (int) $user->id,
            'masked_contact' => LogRedactor::maskContact((string) ($user->phone ?? $user->email)),
            'exception' => $error,
        ]);

        $auditLogService->log(
            AuditAction::PasswordRecoveryWhatsappDeliveryFailed,
            $user,
            null,
            [],
            [
                'user_id' => (int) $user->id,
                'channel' => $this->channel,
                'exception' => $error,
            ],
        );
    }
}
