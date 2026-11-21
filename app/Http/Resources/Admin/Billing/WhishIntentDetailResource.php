<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Billing;

use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The selected intent on the admin Whish Pay page: status, links and the event log, newest first.
 *
 * @mixin WhishPaymentIntent
 */
final class WhishIntentDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var WhishPaymentIntent $intent */
        $intent = $this->resource;

        return [
            'external_id' => (string) $intent->external_id,
            'status' => $intent->status->value,
            'purpose' => $intent->purpose->value,
            'amount_label' => CurrencyFormatter::format((float) $intent->amount, strtoupper((string) $intent->currency)).' '.strtoupper((string) $intent->currency),
            'collect_url' => filled($intent->collect_url) ? (string) $intent->collect_url : '',
            'last_error' => filled($intent->last_error) ? (string) $intent->last_error : '',
            'payer_phone' => filled($intent->payer_phone) ? (string) $intent->payer_phone : '',
            'linked_records' => 'payment #'.($intent->payment_id ?: '—').' · subscription #'.($intent->subscription_id ?: '—'),
            'events' => $this->events($intent),
            'provider_response_json' => (string) json_encode($intent->provider_response ?? new \stdClass, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * @return list<array{at: string, type: string, payload_json: string}>
     */
    private function events(WhishPaymentIntent $intent): array
    {
        $events = [];

        foreach (array_reverse($intent->event_log ?? []) as $event) {
            if (! is_array($event)) {
                continue;
            }

            $payload = $event['payload'] ?? null;
            $events[] = [
                'at' => (string) ($event['at'] ?? ''),
                'type' => (string) ($event['type'] ?? 'event'),
                'payload_json' => is_array($payload) && $payload !== []
                    ? (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                    : '',
            ];
        }

        return $events;
    }
}
