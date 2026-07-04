<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Models\Payment;
use Illuminate\Support\Str;

final class PaymentTableRowFormatter
{
    private const PLAN_NAME_LIMIT = 28;

    private const THERAPIST_NAME_LIMIT = 36;

    private const THERAPIST_EMAIL_LIMIT = 32;

    private const INVOICE_NUMBER_LIMIT = 24;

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

    /**
     * @return array<string, mixed>
     */
    public static function formatAdminRow(Payment $payment): array
    {
        $payment->loadMissing([
            'subscription.plan',
            'subscription.therapist.therapistProfile',
        ]);

        $status = self::resolveStatus($payment);
        $planName = self::resolvePlanName($payment);
        $truncatedPlan = self::truncate($planName, self::PLAN_NAME_LIMIT);

        $therapist = $payment->subscription?->therapist;
        $fullName = $therapist?->fullName() ?? '—';
        $truncatedName = self::truncate($fullName, self::THERAPIST_NAME_LIMIT);

        $email = trim((string) ($therapist?->email ?? ''));
        $truncatedEmail = self::truncate($email !== '' ? $email : '—', self::THERAPIST_EMAIL_LIMIT);

        $invoiceRaw = self::formatInvoiceNumber($payment);
        $truncatedInvoice = self::truncate($invoiceRaw, self::INVOICE_NUMBER_LIMIT);

        $billingDate = $payment->paid_at ?? $payment->created_at;

        return [
            'id' => (int) $payment->id,
            'therapist_name' => $truncatedName['text'],
            'therapist_name_title' => $truncatedName['title'],
            'therapist_email' => $truncatedEmail['text'],
            'therapist_email_title' => $truncatedEmail['title'],
            'therapist_initials' => $therapist !== null ? $therapist->initials() : '—',
            'therapist_profile_id' => $therapist?->therapistProfile?->id,
            'plan_name' => $truncatedPlan['text'],
            'plan_name_title' => $truncatedPlan['title'],
            'amount' => self::formatMoney($payment->amount, $payment->currency),
            'status_label' => $status['label'],
            'status_variant' => $status['variant'],
            'billing_date' => $billingDate !== null ? $billingDate->format('Y-m-d') : '—',
            'invoice_number' => $truncatedInvoice['text'],
            'invoice_number_title' => $truncatedInvoice['title'],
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
