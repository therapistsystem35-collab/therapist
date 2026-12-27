<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Billing;

use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Support\WhishUrlBuilder;
use App\Domains\Subscriptions\Whish\WhishPayClient;
use App\Http\Data\Physio\Subscription\WhishFlashData;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/** GET /api/admin/whish-pay: the Whish Pay setup, recent intents, the ones to review and the selected one. */
final class WhishPayPageData extends Data
{
    /**
     * @param  list<WhishIntentData>  $intents
     * @param  list<WhishIntentData>  $review
     */
    public function __construct(
        public WhishConfigData $config,
        public ?WhishFlashData $flash,
        public array $intents,
        public array $review,
        public ?WhishIntentDetailData $selected,
    ) {}

    /**
     * @param  Collection<int, WhishPaymentIntent>  $intents
     * @param  array<string, mixed>|null  $flash
     * @param  Collection<int, WhishPaymentIntent>  $review
     */
    public static function forPage(Collection $intents, ?WhishPaymentIntent $selected, ?array $flash, Collection $review): self
    {
        $publicBase = WhishUrlBuilder::publicBaseUrl();
        $row = static fn (WhishPaymentIntent $intent): WhishIntentData => WhishIntentData::forIntent($intent);

        return new self(
            config: new WhishConfigData(
                enabled: (bool) config('services.whish.enabled'),
                configured: app(WhishPayClient::class)->isConfigured(),
                baseUrl: (string) config('services.whish.base_url'),
                websiteUrl: (string) config('services.whish.website_url'),
                publicBaseUrl: $publicBase,
                currency: (string) config('services.whish.currency', 'USD'),
                successCallbackExample: $publicBase.'/whish/callback/success?externalId=EXAMPLE',
            ),
            flash: $flash !== null ? new WhishFlashData((string) ($flash['type'] ?? 'info'), (string) ($flash['message'] ?? '')) : null,
            intents: $intents->map($row)->values()->all(),
            review: $review->map($row)->values()->all(),
            selected: $selected !== null ? WhishIntentDetailData::forIntent($selected) : null,
        );
    }
}
