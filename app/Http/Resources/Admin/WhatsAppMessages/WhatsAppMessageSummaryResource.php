<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\WhatsAppMessages;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The status cards of the admin WhatsApp Messages page, from WhatsAppMessageAdminService::summary(). Each
 * count equals the list total after its card is chosen as the status filter.
 */
final class WhatsAppMessageSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $summary */
        $summary = $this->resource;

        return [
            'sent' => $summary['sent'],
            'delivered' => $summary['delivered'],
            'read' => $summary['read'],
            'read_percent' => $summary['read_percent'],
            'problems' => $summary['problems'],
            'not_sent' => $summary['not_sent'],
            'failed' => $summary['failed'],
            'failure_rate' => $summary['failure_rate'],
            'top_reason' => $summary['top_reason'],
        ];
    }
}
