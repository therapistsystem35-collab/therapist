<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Billing;

use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use stdClass;

/** The selected Whish payment intent, with its event log. */
#[MapOutputName(SnakeCaseMapper::class)]
final class WhishIntentDetailData extends Data
{
    /**
     * @param  list<WhishEventData>  $events
     */
    public function __construct(
        public string $externalId,
        public string $status,
        public string $purpose,
        public string $amountLabel,
        public string $collectUrl,
        public string $lastError,
        public string $payerPhone,
        public string $linkedRecords,
        public array $events,
        /** Null until Whish reports the money as paid. */
        public ?bool $amountVerified,
        /** An open admin task: money reported, no days given. */
        public bool $needsReview,
        public bool $canApply,
        public string $providerResponseJson,
    ) {}

    public static function forIntent(WhishPaymentIntent $intent): self
    {
        $currency = strtoupper((string) $intent->currency);
        $events = [];

        foreach (array_reverse($intent->event_log ?? []) as $event) {
            if (! is_array($event)) {
                continue;
            }

            $payload = $event['payload'] ?? null;
            $events[] = new WhishEventData(
                at: (string) ($event['at'] ?? ''),
                type: (string) ($event['type'] ?? 'event'),
                payloadJson: is_array($payload) && $payload !== [] ? (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '',
            );
        }

        return new self(
            externalId: (string) $intent->external_id,
            status: $intent->status->value,
            purpose: $intent->purpose->value,
            amountLabel: CurrencyFormatter::format((float) $intent->amount, $currency).' '.$currency,
            collectUrl: filled($intent->collect_url) ? (string) $intent->collect_url : '',
            lastError: filled($intent->last_error) ? (string) $intent->last_error : '',
            payerPhone: filled($intent->payer_phone) ? (string) $intent->payer_phone : '',
            linkedRecords: 'payment #'.($intent->payment_id ?: '—').' · subscription #'.($intent->subscription_id ?: '—'),
            events: $events,
            amountVerified: isset($intent->context['paid_confirmed_at']) ? (bool) ($intent->context['amount_verified'] ?? false) : null,
            needsReview: isset($intent->context['needs_review']) && $intent->status !== WhishPaymentIntentStatus::Success,
            canApply: app(WhishCheckoutService::class)->canApplyNow($intent),
            providerResponseJson: (string) json_encode($intent->provider_response ?? new stdClass, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );
    }
}
