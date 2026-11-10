<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Repositories;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

interface IWhatsAppOrphanEventRepository
{
    /**
     * Keeps a webhook event whose wamid has no outbound_messages row yet. The same event delivered
     * twice is stored once.
     *
     * @param  array{error_code?: ?string, error_title?: ?string, error_message?: ?string, error_details?: ?string, pricing_category?: ?string, billable?: ?bool, button_text?: ?string, raw?: array<string, mixed>}  $fields
     */
    public function store(string $wamid, string $type, CarbonImmutable $occurredAt, string $dedupeKey, array $fields = []): void;

    /** Clears the raw webhook object of events received before $cutoff. Returns rows changed. */
    public function clearRawPayloadsBefore(CarbonInterface $cutoff): int;
}
