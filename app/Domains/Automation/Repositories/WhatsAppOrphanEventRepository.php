<?php

declare(strict_types=1);

namespace App\Domains\Automation\Repositories;

use App\Domains\Automation\Interface\Repositories\IWhatsAppOrphanEventRepository;
use App\Domains\Automation\Models\WhatsAppOrphanEvent;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class WhatsAppOrphanEventRepository implements IWhatsAppOrphanEventRepository
{
    public function store(string $wamid, string $type, CarbonImmutable $occurredAt, string $dedupeKey, array $fields = []): void
    {
        $raw = $fields['raw'] ?? [];

        // A concurrent copy of the same webhook may insert first; the unique key keeps one.
        WhatsAppOrphanEvent::query()->insertOrIgnore([
            'wamid' => $wamid,
            'type' => $type,
            'occurred_at' => $occurredAt,
            'error_code' => isset($fields['error_code']) ? mb_substr((string) $fields['error_code'], 0, 32) : null,
            'error_title' => isset($fields['error_title']) ? mb_substr((string) $fields['error_title'], 0, 255) : null,
            'error_message' => $fields['error_message'] ?? null,
            'error_details' => $fields['error_details'] ?? null,
            'pricing_category' => isset($fields['pricing_category']) ? mb_substr((string) $fields['pricing_category'], 0, 40) : null,
            'billable' => $fields['billable'] ?? null,
            'button_text' => isset($fields['button_text']) ? mb_substr((string) $fields['button_text'], 0, 255) : null,
            'raw' => $raw !== [] ? encrypt(json_encode($raw), false) : null,
            'dedupe_key' => $dedupeKey,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function clearRawPayloadsBefore(CarbonInterface $cutoff): int
    {
        return WhatsAppOrphanEvent::query()
            ->whereNotNull('raw')
            ->where('created_at', '<', $cutoff)
            ->update(['raw' => null, 'updated_at' => now()]);
    }
}
