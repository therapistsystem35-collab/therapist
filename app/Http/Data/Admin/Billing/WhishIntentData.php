<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Billing;

use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use Illuminate\Support\Str;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A Whish payment intent in a list. */
#[MapOutputName(SnakeCaseMapper::class)]
final class WhishIntentData extends Data
{
    public function __construct(
        public string $externalId,
        public string $summary,
        public string $lastError,
    ) {}

    public static function forIntent(WhishPaymentIntent $intent): self
    {
        return new self(
            externalId: (string) $intent->external_id,
            summary: $intent->purpose->value.' · '.CurrencyFormatter::format((float) $intent->amount, strtoupper((string) $intent->currency)).' · '.$intent->status->value,
            lastError: filled($intent->last_error) ? Str::limit((string) $intent->last_error, 120) : '',
        );
    }
}
