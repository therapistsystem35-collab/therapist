<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Gateways;

use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway;
use App\Domains\Subscriptions\Interface\Repositories\IPaymentRepository;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use Illuminate\Support\Str;

final class DemoSubscriptionPaymentGateway implements ISubscriptionPaymentGateway
{
    public const PROVIDER = 'demo';

    public const DEFAULT_CURRENCY = 'USD';

    public function __construct(
        private readonly IPaymentRepository $paymentRepository,
    ) {}

    public function charge(Subscription $subscription, float $amount, string $currency = self::DEFAULT_CURRENCY): Payment
    {
        $subscription->loadMissing('plan');

        $transactionId = 'demo_'.Str::uuid()->toString();
        $invoiceNumber = $this->buildInvoiceNumber($subscription);
        $paidAt = now();
        $roundedAmount = round($amount, 2);
        $planName = $subscription->plan?->name
            ?? (is_array($subscription->plan_json) ? (string) ($subscription->plan_json['name'] ?? 'Subscription plan') : 'Subscription plan');

        // Custom admin terms have no catalog discount id — carry the percentage instead.
        $discountSnapshot = $subscription->discount_json;
        $customDiscountPercent = (is_array($discountSnapshot)
            && ($discountSnapshot['source'] ?? null) === SubscriptionPlanPricing::CUSTOM_DISCOUNT_SOURCE)
                ? (float) ($discountSnapshot['discount_value'] ?? 0)
                : null;

        return $this->paymentRepository->create([
            'subscription_id' => (int) $subscription->id,
            'amount' => $roundedAmount,
            'currency' => strtoupper($currency),
            'payment_provider' => self::PROVIDER,
            'transaction_id' => $transactionId,
            'status' => PaymentStatus::Paid,
            'paid_at' => $paidAt,
            'failed_at' => null,
            'invoice_number' => $invoiceNumber,
            'notes' => 'Demo payment — simulated checkout for local development and QA.',
            'provider_response' => [
                'mode' => 'demo',
                'gateway' => self::PROVIDER,
                'transaction_id' => $transactionId,
                'invoice_number' => $invoiceNumber,
                'status' => 'succeeded',
                'amount' => $roundedAmount,
                'amount_cents' => (int) round($roundedAmount * 100),
                'currency' => strtoupper($currency),
                'therapist_user_id' => (int) $subscription->therapist_id,
                'subscription_id' => (int) $subscription->id,
                'plan_id' => $subscription->plan_id !== null ? (int) $subscription->plan_id : null,
                'plan_name' => $planName,
                'duration_months' => $subscription->duration,
                'discount_id' => $subscription->discount_id,
                'custom_discount_percent' => $customDiscountPercent,
                'card' => [
                    'brand' => 'visa',
                    'last4' => '4242',
                    'exp_month' => 12,
                    'exp_year' => (int) now()->addYear()->format('Y'),
                ],
                'billing' => [
                    'name' => 'Demo Therapist',
                    'email' => 'billing.demo@theralink.local',
                    'country' => 'LB',
                ],
                'processed_at' => $paidAt->toIso8601String(),
                'message' => 'Demo payment completed successfully.',
            ],
        ]);
    }

    private function buildInvoiceNumber(Subscription $subscription): string
    {
        return sprintf(
            'INV-%s-%06d',
            now()->format('Y'),
            (int) $subscription->id,
        );
    }
}
