<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Whish\Services\WhishSubscriptionFulfillmentService;
use Illuminate\Support\Str;

final class SubscriptionTableRowFormatter
{
    private const PLAN_NAME_LIMIT = 28;

    private const DISCOUNT_LIMIT = 18;

    private const NOTES_LIMIT = 42;

    public static function formatRow(Subscription $subscription): array
    {
        return self::formatHistoryRow($subscription);
    }

    /**
     * @return array<string, mixed>
     */
    public static function formatHistoryRow(Subscription $subscription): array
    {
        $planName = self::resolvePlanName($subscription);

        $status = self::resolveStatus($subscription);
        $notes = ($subscription->notes !== null && trim($subscription->notes) !== '')
            ? trim($subscription->notes)
            : null;

        return [
            'id' => (int) $subscription->id,
            'record_type' => 'subscription',
            'sort_at' => $subscription->created_at?->getTimestamp() ?? 0,
            'plan_name' => self::truncate($planName, self::PLAN_NAME_LIMIT),
            'duration' => self::formatDuration($subscription->duration),
            'total_price' => PlatformMoney::format($subscription->total_price),
            'discount' => self::truncate(self::formatDiscountSnapshot($subscription->discount_json), self::DISCOUNT_LIMIT),
            'cancelled_at' => $subscription->cancelled_at?->format('Y-m-d H:i') ?? '—',
            'notes' => self::truncate($notes, self::NOTES_LIMIT),
            'status_label' => $status['label'],
            'status_variant' => $status['variant'],
            'notes_full' => '',
            'has_notes' => false,
            'created_at' => self::formatCreatedAt($subscription),
            'receipt_payment_id' => $subscription->payments
                ->first(static fn ($payment): bool => $payment->status === PaymentStatus::Paid
                    && $payment->payment_provider === WhishSubscriptionFulfillmentService::PROVIDER)
                ?->id,
        ];
    }

    public static function formatDuration(?int $months): string
    {
        if ($months === null || $months <= 0) {
            return '—';
        }

        return $months === 1 ? '1 month' : $months.' months';
    }

    /**
     * @return array{label: string, variant: string}
     */
    public static function resolveStatus(Subscription $subscription): array
    {
        return match ($subscription->status) {
            SubscriptionStatus::Cancelled => ['label' => 'Cancelled', 'variant' => 'danger'],
            SubscriptionStatus::Expired => ['label' => 'Expired', 'variant' => 'gray'],
            SubscriptionStatus::Active => ['label' => 'Active', 'variant' => 'success'],
        };
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    public static function formatDiscountSnapshot(?array $snapshot): string
    {
        if ($snapshot === null || $snapshot === []) {
            return 'None';
        }

        $type = $snapshot['discount_type'] ?? null;
        $value = (float) ($snapshot['discount_value'] ?? 0);

        if ($type === 'percentage') {
            return rtrim(rtrim(number_format($value, 2), '0'), '.').'%';
        }

        return PlatformMoney::format($value);
    }

    /**
     * @return array{text: string, title: string}
     */
    public static function truncate(?string $text, int $limit): array
    {
        if ($text === null || trim($text) === '') {
            return ['text' => '—', 'title' => ''];
        }

        $full = trim($text);
        $display = Str::limit($full, $limit, '...');

        return [
            'text' => $display,
            'title' => $display !== $full ? $full : '',
        ];
    }

    private static function formatCreatedAt(Subscription $subscription): string
    {
        if ($subscription->created_at === null) {
            return '—';
        }

        return $subscription->created_at->format('Y-m-d')."\u{00a0}".$subscription->created_at->format('H:i');
    }

    private static function resolvePlanName(Subscription $subscription): string
    {
        if ($subscription->plan_id === null) {
            $planJson = $subscription->plan_json;

            if (is_array($planJson) && ($planJson['type'] ?? null) === 'manual_extension') {
                $days = (int) ($planJson['days_added'] ?? 0);

                return $days > 0
                    ? 'Manual extension ('.$days.' days)'
                    : 'Manual extension';
            }

            return 'Manual extension';
        }

        return $subscription->plan?->name
            ?? (is_array($subscription->plan_json) ? (string) ($subscription->plan_json['name'] ?? '—') : '—');
    }
}
