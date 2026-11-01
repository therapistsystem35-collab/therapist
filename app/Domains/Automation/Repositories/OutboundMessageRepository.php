<?php

declare(strict_types=1);

namespace App\Domains\Automation\Repositories;

use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Models\OutboundMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class OutboundMessageRepository implements IOutboundMessageRepository
{
    public function recordAccepted(
        ?string $providerSid,
        string $templateKey,
        ?int $therapistId,
        ?int $userId,
        string $providerStatus,
        string $provider = 'twilio',
        ?MessageContext $context = null,
        ?string $recipientHash = null,
    ): void {
        $attributes = [
            'therapist_id' => $therapistId,
            'user_id' => $userId,
            'provider' => $provider,
            'template_key' => $templateKey,
            'context_type' => $context?->type,
            'context_id' => $context?->id,
            'recipient_hash' => $recipientHash,
            'status' => $this->normalizeStatus($providerStatus, OutboundMessage::STATUS_SENT),
            'queued_at' => now(),
            'sent_at' => now(),
        ];

        if ($providerSid === null) {
            OutboundMessage::query()->create($attributes);

            return;
        }

        // A provider id is logged once, so recording the same accepted message again is a no-op.
        OutboundMessage::query()->firstOrCreate(['provider_sid' => $providerSid], $attributes);
    }

    public function recordFailedSend(
        string $templateKey,
        ?int $therapistId,
        ?int $userId,
        ?string $errorCode,
        string $provider = 'twilio',
        ?MessageContext $context = null,
        ?string $recipientHash = null,
    ): void {
        OutboundMessage::query()->create([
            'therapist_id' => $therapistId,
            'user_id' => $userId,
            'provider' => $provider,
            'template_key' => $templateKey,
            'context_type' => $context?->type,
            'context_id' => $context?->id,
            'recipient_hash' => $recipientHash,
            'status' => OutboundMessage::STATUS_FAILED,
            'error_code' => $errorCode !== null ? mb_substr($errorCode, 0, 32) : null,
            'queued_at' => now(),
            'failed_at' => now(),
        ]);
    }

    public function applyReceipt(string $providerSid, string $providerStatus, ?string $errorCode): bool
    {
        $message = OutboundMessage::query()->where('provider_sid', $providerSid)->first();

        if ($message === null) {
            return false;
        }

        $status = $this->normalizeStatus($providerStatus, null);

        if ($status === null) {
            return true;
        }

        // Receipts can arrive out of order: never move a message backwards.
        if ($this->rank($status) < $this->rank((string) $message->status)) {
            return true;
        }

        $attributes = ['status' => $status];

        if ($status === OutboundMessage::STATUS_SENT && $message->sent_at === null) {
            $attributes['sent_at'] = now();
        }

        if (in_array($status, [OutboundMessage::STATUS_DELIVERED, OutboundMessage::STATUS_READ], true) && $message->delivered_at === null) {
            $attributes['delivered_at'] = now();
        }

        if ($status === OutboundMessage::STATUS_FAILED) {
            $attributes['failed_at'] = $message->failed_at ?? now();
            $attributes['error_code'] = $errorCode !== null ? mb_substr($errorCode, 0, 32) : $message->error_code;
        }

        $message->forceFill($attributes)->save();

        return true;
    }

    public function applyStatus(
        string $providerSid,
        string $status,
        CarbonImmutable $at,
        ?string $errorCode = null,
        ?string $errorTitle = null,
    ): ?OutboundMessage {
        $next = $this->normalizeStatus($status, null);

        if ($next === null) {
            return null;
        }

        return DB::transaction(function () use ($providerSid, $next, $at, $errorCode, $errorTitle): ?OutboundMessage {
            /** @var OutboundMessage|null $message */
            $message = OutboundMessage::query()
                ->where('provider_sid', $providerSid)
                ->lockForUpdate()
                ->first();

            if ($message === null || ! $this->movesForward((string) $message->status, $next)) {
                return null;
            }

            $attributes = ['status' => $next];

            if ($next === OutboundMessage::STATUS_SENT && $message->sent_at === null) {
                $attributes['sent_at'] = $at;
            }

            // A read message was delivered, even when Meta skips the delivered status.
            if (in_array($next, [OutboundMessage::STATUS_DELIVERED, OutboundMessage::STATUS_READ], true) && $message->delivered_at === null) {
                $attributes['delivered_at'] = $at;
            }

            if ($next === OutboundMessage::STATUS_READ) {
                $attributes['read_at'] = $at;
            }

            if ($next === OutboundMessage::STATUS_FAILED) {
                $attributes['failed_at'] = $at;
                $attributes['error_code'] = $errorCode !== null ? mb_substr($errorCode, 0, 32) : null;
                $attributes['error_title'] = $errorTitle !== null ? mb_substr($errorTitle, 0, 255) : null;
            }

            $message->forceFill($attributes)->save();

            return $message;
        });
    }

    private function movesForward(string $current, string $next): bool
    {
        if ($current === OutboundMessage::STATUS_FAILED) {
            return false;
        }

        return $this->rank($next) > $this->rank($current);
    }

    private function normalizeStatus(string $providerStatus, ?string $default): ?string
    {
        return match (strtolower($providerStatus)) {
            'queued', 'accepted', 'scheduled', 'sending' => OutboundMessage::STATUS_QUEUED,
            'sent' => OutboundMessage::STATUS_SENT,
            'delivered' => OutboundMessage::STATUS_DELIVERED,
            'read' => OutboundMessage::STATUS_READ,
            'failed', 'undelivered' => OutboundMessage::STATUS_FAILED,
            default => $default,
        };
    }

    private function rank(string $status): int
    {
        return match ($status) {
            OutboundMessage::STATUS_QUEUED => 1,
            OutboundMessage::STATUS_SENT => 2,
            OutboundMessage::STATUS_DELIVERED => 3,
            OutboundMessage::STATUS_READ => 4,
            OutboundMessage::STATUS_FAILED => 5,
            default => 0,
        };
    }
}
