<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Billing;

use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * One intent in the admin Whish Pay "recent intents" list.
 *
 * @mixin WhishPaymentIntent
 */
final class WhishIntentRowResource extends JsonResource
{
    /**
     * @return array{external_id: string, summary: string, last_error: string}
     */
    public function toArray(Request $request): array
    {
        /** @var WhishPaymentIntent $intent */
        $intent = $this->resource;

        return [
            'external_id' => (string) $intent->external_id,
            'summary' => $intent->purpose->value.' · '.CurrencyFormatter::format((float) $intent->amount, strtoupper((string) $intent->currency)).' · '.$intent->status->value,
            'last_error' => filled($intent->last_error) ? Str::limit((string) $intent->last_error, 120) : '',
        ];
    }
}
