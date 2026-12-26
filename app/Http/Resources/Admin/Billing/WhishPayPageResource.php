<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Billing;

use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Support\WhishUrlBuilder;
use App\Domains\Subscriptions\Whish\WhishPayClient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The admin Whish Pay test page. Channel and secret are never returned.
 */
final class WhishPayPageResource extends JsonResource
{
    /**
     * @param  Collection<int, WhishPaymentIntent>  $intents
     * @param  array<string, mixed>|null  $flash  the return-from-Whish session flash
     * @param  Collection<int, WhishPaymentIntent>  $review  open admin tasks
     */
    public function __construct(
        private readonly Collection $intents,
        private readonly ?WhishPaymentIntent $selected,
        private readonly ?array $flash,
        private readonly Collection $review,
    ) {
        parent::__construct($intents);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $publicBase = WhishUrlBuilder::publicBaseUrl();

        return [
            'config' => [
                'enabled' => (bool) config('services.whish.enabled'),
                'configured' => app(WhishPayClient::class)->isConfigured(),
                'base_url' => (string) config('services.whish.base_url'),
                'website_url' => (string) config('services.whish.website_url'),
                'public_base_url' => $publicBase,
                'currency' => (string) config('services.whish.currency', 'USD'),
                'success_callback_example' => $publicBase.'/whish/callback/success?externalId=EXAMPLE',
            ],
            'flash' => $this->flash !== null ? [
                'type' => (string) ($this->flash['type'] ?? 'info'),
                'message' => (string) ($this->flash['message'] ?? ''),
            ] : null,
            'intents' => WhishIntentRowResource::collection($this->intents)->resolve($request),
            'review' => WhishIntentRowResource::collection($this->review)->resolve($request),
            'selected' => $this->selected !== null ? (new WhishIntentDetailResource($this->selected))->resolve($request) : null,
        ];
    }
}
