<?php

declare(strict_types=1);

namespace App\Domains\Automation\Jobs;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Jobs\Concerns\DefersWhatsAppSends;
use App\Domains\Settings\Services\AdminSettingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * A message a synchronous caller could not send at once because the budget held it (activation,
 * login ready). Encrypted: the message can carry an activation token. The kill switch is checked
 * again before every try, and the message stops after whatsapp.deferral_deadline_hours.
 */
final class SendQueuedWhatsAppJob implements ShouldBeEncrypted, ShouldQueue
{
    use DefersWhatsAppSends;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public readonly MessageData $message,
        public readonly ?WhatsAppQueuedAudit $sentAudit = null,
    ) {
        $this->onQueue(WhatsAppSendClass::for($message)->queue());
    }

    public function handle(IMessageChannel $channel, AdminSettingService $adminSettingService, AuditLogService $auditLogService): void
    {
        $template = $this->message->template?->template->metaName();

        if ($this->whatsAppDeferralExpired()) {
            $this->report('whatsapp.queued_send_expired', 'warning', $template);
            $this->recordDroppedWhatsAppSend($this->message);

            return;
        }

        if (WhatsAppSendClass::for($this->message) === WhatsAppSendClass::Standard && ! $adminSettingService->areWhatsAppRemindersEnabled()) {
            Log::info('whatsapp.queued_send_skipped_disabled', ['template' => $template]);

            return;
        }

        try {
            $channel->send($this->message);
        } catch (WhatsAppSendDeferred $deferred) {
            if (! $this->deferWhatsAppSend($deferred)) {
                $this->report('whatsapp.queued_send_failed', 'error', $template, $deferred->getPrevious() ?? $deferred);
            }

            return;
        } catch (MessageDeliveryException $e) {
            $this->report('whatsapp.queued_send_failed', 'error', $template, $e);

            return;
        }

        $audit = $this->sentAudit;

        if ($audit !== null) {
            $auditLogService->log($audit->action, null, $audit->actorId, [], $audit->newValues, $audit->entityType, $audit->entityId);
        }
    }

    protected function freshWhatsAppSendCopy(): static
    {
        return new self($this->message, $this->sentAudit);
    }

    private function report(string $event, string $level, ?string $template, ?\Throwable $e = null): void
    {
        try {
            SystemErrorReporter::report($event, $level, [
                'template' => $template,
                'deferrals' => $this->deferrals,
                'exception_class' => $e !== null ? $e::class : null,
                'message' => $e !== null ? LogRedactor::maskSensitiveSubstrings($e->getMessage()) : null,
            ], $e);
        } catch (\Throwable) {
            // Logging must never throw.
        }
    }
}
