<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Presenters;

use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Repositories\WhishPaymentIntentRepository;

/**
 * The message a therapist reads after coming back from Whish. Built when it is read, so it is in the
 * request's language and says the plan is active only when the payment has been applied.
 */
final class WhishReturnMessage
{
    /** Where the SPA shell keeps the redirect's flash until the API reads it. */
    public const string SESSION_KEY = 'whish_physio_flash';

    public function __construct(
        private readonly WhishPaymentIntentRepository $intents,
    ) {}

    /**
     * @return array{type: string, message: string}|null
     */
    public function present(mixed $flash, int $therapistUserId): ?array
    {
        if (! is_array($flash) || ! isset($flash['type'])) {
            return null;
        }

        $intent = $this->intents->findByExternalId((string) ($flash['external_id'] ?? ''));
        $status = (int) $intent?->initiated_by_user_id === $therapistUserId ? $intent?->status : null;

        [$type, $key] = match (true) {
            $status === WhishPaymentIntentStatus::Success => ['success', 'confirmed'],
            $status === WhishPaymentIntentStatus::Error => ['error', 'not_applied'],
            $flash['type'] === 'success' => ['success', 'awaiting'],
            default => ['error', 'not_completed'],
        };

        return ['type' => $type, 'message' => __("subscription.whish_return.{$key}")];
    }
}
