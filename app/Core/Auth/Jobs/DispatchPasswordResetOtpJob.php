<?php

declare(strict_types=1);

namespace App\Core\Auth\Jobs;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Encrypted: the payload carries the plain code, so it may not sit readable in the jobs or
 * failed_jobs tables. A delivery error has the code removed before it is logged or audited.
 */
final class DispatchPasswordResetOtpJob implements ShouldBeEncrypted, ShouldQueue
{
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
    ) {}

    public function handle(IMessageChannel $channel, AuditLogService $auditLogService): void
    {
        /** @var User|null $user */
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        $rateLimitKey = 'password-reset-otp:'.$user->id;

        try {
            if ($this->channel === 'whatsapp') {
                $phone = trim((string) ($this->phone ?? $user->phone ?? ''));

                if ($phone === '') {
                    return;
                }

                $channel->send(new MessageData(
                    to: 'whatsapp:'.$phone,
                    body: '',
                    variables: ['1' => $this->plainOtp],
                    contentSid: (string) config('services.twilio.whatsapp_otp_template'),
                    // verification_code is approved in English only.
                    template: WhatsAppTemplateMessage::verificationCode($this->plainOtp),
                ));
            } else {
                $user->notify(new ResetPasswordNotification($this->plainOtp));
            }
        } catch (MessageDeliveryException $exception) {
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
                'password_recovery.whatsapp_delivery_failed',
                $user,
                null,
                [],
                [
                    'user_id' => (int) $user->id,
                    'channel' => $this->channel,
                    'exception' => $error,
                ],
            );

            return;
        }

        Log::debug('OTP: code generated and dispatched', [
            'user_id' => (int) $user->id,
            'masked_contact' => LogRedactor::maskContact((string) ($user->phone ?? $user->email)),
            'channel' => $this->channel,
        ]);

        $auditLogService->log(
            'password_recovery.otp_sent',
            $user,
            null,
            [],
            [
                'user_id' => (int) $user->id,
                'channel' => $this->channel,
            ],
        );
    }
}
