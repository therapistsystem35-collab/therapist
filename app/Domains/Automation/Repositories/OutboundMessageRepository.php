<?php

declare(strict_types=1);

namespace App\Domains\Automation\Repositories;

use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Models\WhatsAppOrphanEvent;
use App\Domains\Automation\Support\WhatsAppProvider;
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
        string $provider = WhatsAppProvider::META,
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
            'last_status_at' => now(),
        ];

        if ($providerSid === null) {
            OutboundMessage::query()->create($attributes);

            return;
        }

        // A provider id is logged once, so recording the same accepted message again is a no-op.
        $message = OutboundMessage::query()->firstOrCreate(['provider_sid' => $providerSid], $attributes);

        if ($message->wasRecentlyCreated) {
            $this->applyOrphanEvents($providerSid);
        }
    }

    public function recordFailedSend(
        string $templateKey,
        ?int $therapistId,
        ?int $userId,
        ?string $errorCode,
        string $provider = WhatsAppProvider::META,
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
            'last_status_at' => now(),
        ]);
    }

    public function recordNotSent(
        string $templateKey,
        ?int $therapistId,
        string $reason,
        ?MessageContext $context = null,
        ?string $recipientHash = null,
    ): void {
        $this->recordFailedSend($templateKey, $therapistId, null, $reason, WhatsAppProvider::META, $context, $recipientHash);
    }

    public function existsForProviderSid(string $providerSid): bool
    {
        return OutboundMessage::query()->where('provider_sid', $providerSid)->exists();
    }

    public function applyStatus(
        string $providerSid,
        string $status,
        CarbonImmutable $at,
        ?string $errorCode = null,
        ?string $errorTitle = null,
        array $details = [],
    ): ?OutboundMessage {
        $next = $this->normalizeStatus($status, null);

        if ($next === null) {
            return null;
        }

        return DB::transaction(function () use ($providerSid, $next, $at, $errorCode, $errorTitle, $details): ?OutboundMessage {
            /** @var OutboundMessage|null $message */
            $message = OutboundMessage::query()
                ->where('provider_sid', $providerSid)
                ->lockForUpdate()
                ->first();

            if ($message === null) {
                return null;
            }

            $pricing = $details['pricing'] ?? null;

            // Pricing comes once, usually with "sent"; keep the first report even when the status
            // itself does not move.
            if ($pricing !== null && $message->pricing_category === null && $message->billable === null) {
                $message->forceFill([
                    'pricing_category' => isset($pricing['category']) ? mb_substr((string) $pricing['category'], 0, 40) : null,
                    'billable' => $pricing['billable'] ?? null,
                ]);
            }

            if (! $this->movesForward((string) $message->status, $next)) {
                if ($message->isDirty()) {
                    $message->save();
                }

                return null;
            }

            $attributes = ['status' => $next, 'last_status_at' => $at];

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
                $attributes['error_message'] = $details['error_message'] ?? null;
                $attributes['error_details'] = $details['error_details'] ?? null;
            }

            $message->forceFill($attributes)->save();

            return $message;
        });
    }

    public function recordButtonTap(string $providerSid, ?string $text, CarbonImmutable $at): bool
    {
        return DB::transaction(function () use ($providerSid, $text, $at): bool {
            /** @var OutboundMessage|null $message */
            $message = OutboundMessage::query()
                ->where('provider_sid', $providerSid)
                ->lockForUpdate()
                ->first();

            if ($message === null) {
                return false;
            }

            $label = $text !== null ? mb_substr($text, 0, 255) : null;

            // A retried webhook carries the same tap again.
            if ($message->last_button_at?->equalTo($at) && $message->last_button_text === $label) {
                return true;
            }

            $message->forceFill([
                'button_taps' => (int) $message->button_taps + 1,
                'last_button_text' => $label,
                'last_button_at' => $message->last_button_at === null || $at->greaterThan($message->last_button_at) ? $at : $message->last_button_at,
            ])->save();

            return true;
        });
    }

    public function applyOrphanEvents(string $providerSid): int
    {
        if (! $this->existsForProviderSid($providerSid)) {
            return 0;
        }

        $applied = 0;

        foreach (WhatsAppOrphanEvent::query()->where('wamid', $providerSid)->orderBy('occurred_at')->orderBy('id')->get() as $event) {
            if ($event->type === WhatsAppOrphanEvent::TYPE_BUTTON) {
                $this->recordButtonTap($providerSid, $event->button_text, $event->occurred_at);
            } else {
                $this->applyStatus($providerSid, (string) $event->type, $event->occurred_at, $event->error_code, $event->error_title, [
                    'error_message' => $event->error_message,
                    'error_details' => $event->error_details,
                    'pricing' => $event->pricing_category !== null || $event->billable !== null
                        ? ['category' => $event->pricing_category, 'billable' => $event->billable, 'pricing_model' => null, 'type' => null]
                        : null,
                ]);
            }

            $applied++;
        }

        return $applied;
    }

    public function insertBackfill(array $attributes): bool
    {
        return OutboundMessage::query()->insertOrIgnore([
            ...$attributes,
            'updated_at' => now(),
        ]) > 0;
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
