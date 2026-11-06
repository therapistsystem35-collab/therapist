<?php

declare(strict_types=1);

namespace App\Domains\Automation\Repositories;

use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Models\WhatsAppMessage;
use App\Domains\Automation\Support\WhatsAppProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class WhatsAppMessageRepository
{
    private const array RANK = [
        WhatsAppMessage::STATUS_ACCEPTED => 0,
        WhatsAppMessage::STATUS_SENT => 1,
        WhatsAppMessage::STATUS_DELIVERED => 2,
        WhatsAppMessage::STATUS_READ => 3,
    ];

    private const array TIMESTAMP_COLUMNS = [
        WhatsAppMessage::STATUS_SENT => 'sent_at',
        WhatsAppMessage::STATUS_DELIVERED => 'delivered_at',
        WhatsAppMessage::STATUS_READ => 'read_at',
        WhatsAppMessage::STATUS_FAILED => 'failed_at',
    ];

    public function recordAccepted(
        string $providerMessageId,
        ?string $template,
        string $recipientE164,
        ?MessageContext $context,
    ): void {
        WhatsAppMessage::query()->firstOrCreate(
            ['provider_message_id' => $providerMessageId],
            [
                'provider' => WhatsAppProvider::META,
                'template' => $template,
                'recipient_hash' => hash('sha256', $recipientE164),
                'recipient_masked' => LogRedactor::maskPhone($recipientE164),
                'context_type' => $context?->type,
                'context_id' => $context?->id,
                'status' => WhatsAppMessage::STATUS_ACCEPTED,
            ],
        );
    }

    /**
     * Moves the message forward (accepted < sent < delivered < read). Failed is final and wins
     * over everything before it. Returns the row when the status changed, null when the message
     * is unknown or the update would move it backwards.
     */
    public function applyStatus(
        string $providerMessageId,
        string $status,
        CarbonImmutable $at,
        ?string $errorCode = null,
        ?string $errorTitle = null,
    ): ?WhatsAppMessage {
        if (! isset(self::TIMESTAMP_COLUMNS[$status])) {
            return null;
        }

        return DB::transaction(function () use ($providerMessageId, $status, $at, $errorCode, $errorTitle): ?WhatsAppMessage {
            /** @var WhatsAppMessage|null $message */
            $message = WhatsAppMessage::query()
                ->where('provider_message_id', $providerMessageId)
                ->lockForUpdate()
                ->first();

            if ($message === null || ! $this->movesForward((string) $message->status, $status)) {
                return null;
            }

            $changes = [
                'status' => $status,
                self::TIMESTAMP_COLUMNS[$status] => $at,
            ];

            if ($status === WhatsAppMessage::STATUS_FAILED) {
                $changes['error_code'] = $errorCode !== null ? mb_substr($errorCode, 0, 20) : null;
                $changes['error_title'] = $errorTitle !== null ? mb_substr($errorTitle, 0, 255) : null;
            }

            $message->forceFill($changes)->save();

            return $message;
        });
    }

    private function movesForward(string $current, string $next): bool
    {
        if ($current === WhatsAppMessage::STATUS_FAILED) {
            return false;
        }

        if ($next === WhatsAppMessage::STATUS_FAILED) {
            return true;
        }

        return (self::RANK[$next] ?? -1) > (self::RANK[$current] ?? -1);
    }
}
