<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Models\Payment;
use Illuminate\Support\Str;

final class PaymentTableRowFormatter
{
    private const PLAN_NAME_LIMIT = 28;

    /**
     * @return array<string, mixed>
     */
    public static function formatRow(Payment $payment): array
    {
        $payment->loadMissing('subscription.plan');

        $status = self::resolveStatus($payment);
        $planName = self::resolvePlanName($payment);
        $truncatedPlan = self::truncate($planName, self::PLAN_NAME_LIMIT);

        return [
            'id' => (int) $payment->id,
            'plan_name' => $truncatedPlan['text'],
            'plan_name_title' => $truncatedPlan['title'],
            'amount' => self::formatMoney($payment->amount, $payment->currency),
            'status_label' => $status['label'],
            'status_variant' => $status['variant'],
            'invoice_number' => self::formatInvoiceNumber($payment),
            'display_date' => self::formatDisplayDate($payment),
        ];
    }

    public static function formatMoney(float $amount, string $currency = 'USD'): string
    {
        $value = round($amount, 2);
        $formatted = '$'.(($value === floor($value)) ? number_format($value, 0) : number_format($value, 2));

        return $formatted.' '.strtoupper($currency);
    }

    /**
     * @return array{label: string, variant: string}
     */
    private static function resolveStatus(Payment $payment): array
    {
        return match ($payment->status) {
            PaymentStatus::Paid => ['label' => 'Paid', 'variant' => 'success'],
            PaymentStatus::Failed => ['label' => 'Failed', 'variant' => 'danger'],
            PaymentStatus::Pending => ['label' => 'Pending', 'variant' => 'warning'],
            PaymentStatus::Overdue => ['label' => 'Overdue', 'variant' => 'warning'],
            PaymentStatus::Refunded => ['label' => 'Refunded', 'variant' => 'gray'],
        };
    }

    private static function resolvePlanName(Payment $payment): string
    {
        $subscription = $payment->subscription;

        if ($subscription === null) {
            return '—';
        }

        if ($subscription->plan_id !== null) {
            return $subscription->plan?->name
                ?? (is_array($subscription->plan_json) ? (string) ($subscription->plan_json['name'] ?? '—') : '—');
        }

        if (is_array($subscription->plan_json)) {
            return (string) ($subscription->plan_json['name'] ?? '—');
        }

        return '—';
    }

    private static function formatInvoiceNumber(Payment $payment): string
    {
        if ($payment->invoice_number === null || trim($payment->invoice_number) === '') {
            return '—';
        }

        return trim($payment->invoice_number);
    }

    private static function formatDisplayDate(Payment $payment): string
    {
        $date = $payment->paid_at ?? $payment->created_at;

        if ($date === null) {
            return '—';
        }

        return $date->format('Y-m-d')."\u{00a0}".$date->format('H:i');
    }

    /**
     * @return array{text: string, title: string}
     */
    private static function truncate(string $text, int $limit): array
    {
        $full = trim($text);

        if ($full === '') {
            return ['text' => '—', 'title' => ''];
        }

        $display = Str::limit($full, $limit, '...');

        return [
            'text' => $display,
            'title' => $display !== $full ? $full : '',
        ];
    }
}
