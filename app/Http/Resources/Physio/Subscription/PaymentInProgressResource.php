<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Subscription;

use App\Domains\Subscriptions\Whish\Exceptions\PaymentInProgressException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The 422 for a checkout refused because another payment is open: the usual `message` and `errors`,
 * plus `data.payment_in_progress.collect_url` to continue that payment.
 *
 * @property PaymentInProgressException $resource
 */
final class PaymentInProgressResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['payment_in_progress' => ['collect_url' => $this->resource->collectUrl]];
    }

    /**
     * @return array<string, mixed>
     */
    public function with(Request $request): array
    {
        return [
            'message' => $this->resource->getMessage(),
            'errors' => ['subscription' => [$this->resource->getMessage()]],
        ];
    }
}
