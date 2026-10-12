<?php

declare(strict_types=1);

namespace App\Domains\Automation\Repositories;

use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Models\OutboundMessage;

final class OutboundMessageRepository implements IOutboundMessageRepository
{
    public function recordAccepted(?string $providerSid, string $templateKey, ?int $therapistId, ?int $userId, string $providerStatus): void
    {
        OutboundMessage::query()->create([
            'therapist_id' => $therapistId,
            'user_id' => $userId,
            'template_key' => $templateKey,
            'provider_sid' => $providerSid,
            'status' => $this->normalizeStatus($providerStatus, OutboundMessage::STATUS_SENT),
            'queued_at' => now(),
            'sent_at' => now(),
        ]);
    }

    public function recordFailedSend(string $templateKey, ?int $therapistId, ?int $userId, ?string $errorCode): void
    {
        OutboundMessage::query()->create([
            'therapist_id' => $therapistId,
            'user_id' => $userId,
            'template_key' => $templateKey,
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
