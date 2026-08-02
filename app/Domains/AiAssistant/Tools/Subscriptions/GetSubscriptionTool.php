<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Subscriptions;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionAccountService;
use App\Domains\Users\Models\User;

final class GetSubscriptionTool implements IAiTool
{
    public function __construct(
        private readonly ITherapistSubscriptionAccountService $subscriptionAccountService,
    ) {}

    public function name(): string
    {
        return 'getSubscription';
    }

    public function description(): string
    {
        return 'Show your subscription plan, status, and expiry.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => (object) [],
        ];
    }

    public function execute(array $args, ToolExecutionContext $ctx): array
    {
        try {
            ToolAuth::assertActivePhysio($ctx->therapistId);
        } catch (ToolAuthorizationException) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $user = auth()->user();
        if (! $user instanceof User || (int) $user->id !== $ctx->therapistId) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $context = $this->subscriptionAccountService->buildAccountContext($user);
        $plan = is_array($context['current_plan'] ?? null) ? $context['current_plan'] : null;

        return ToolPayloadRedactor::redact([
            'has_active_subscription' => (bool) ($context['has_active_subscription'] ?? false),
            'plan_name' => $context['current_plan_name'] ?? ($plan['plan_name'] ?? null),
            'status' => $plan['status_label'] ?? null,
            'subscription_ends_at' => $context['subscription_ends_at_label'] ?? null,
            'days_remaining' => $context['days_remaining'] ?? null,
            'duration' => $plan['duration_label'] ?? null,
            'price' => $plan['total_price_label'] ?? null,
            'max_patients' => $plan['max_patients'] ?? null,
            'max_storage' => $plan['max_storage_label'] ?? null,
            'is_cancelled_grace_period' => (bool) ($context['is_cancelled_grace_period'] ?? false),
        ], [
            'has_active_subscription',
            'plan_name',
            'status',
            'subscription_ends_at',
            'days_remaining',
            'duration',
            'price',
            'max_patients',
            'max_storage',
            'is_cancelled_grace_period',
        ]);
    }
}
