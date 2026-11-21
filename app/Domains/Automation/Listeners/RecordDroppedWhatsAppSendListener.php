<?php

declare(strict_types=1);

namespace App\Domains\Automation\Listeners;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\Events\WhatsAppSendDropped;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;

/**
 * Writes the failed outbound row of a send a domain dropped. Best effort: a logging error is
 * reported and never reaches the domain that dropped the send.
 */
final class RecordDroppedWhatsAppSendListener
{
    public function __construct(private readonly IOutboundMessageRepository $messages) {}

    public function handle(WhatsAppSendDropped $event): void
    {
        $send = $event->send;

        try {
            $this->messages->recordFailedSend(
                $send->templateKey,
                $send->therapistId,
                $send->userId,
                $send->errorCode,
                $send->provider,
                $send->context,
                $send->recipientHash,
            );
        } catch (\Throwable $e) {
            try {
                SystemErrorReporter::report('whatsapp.outbound_log_failed', 'warning', [
                    'exception_class' => $e::class,
                    'message' => LogRedactor::maskSensitiveSubstrings($e->getMessage()),
                ], $e);
            } catch (\Throwable) {
                // Logging must never throw.
            }
        }
    }
}
