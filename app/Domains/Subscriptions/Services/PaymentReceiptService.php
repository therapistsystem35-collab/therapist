<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Core\Export\ExportLogoHelper;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\History\EndDateChange;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Whish\Services\WhishSubscriptionFulfillmentService;
use Illuminate\Support\Carbon;

/** The facts of one confirmed Whish subscription payment, for the receipt PDF and its email. */
final class PaymentReceiptService
{
    public function __construct(private readonly PdfRenderer $pdfRenderer) {}

    /** The payment, when it has a receipt and belongs to this therapist. */
    public function findForTherapist(int $paymentId, int $therapistUserId): ?Payment
    {
        return Payment::query()
            ->whereKey($paymentId)
            ->where('status', PaymentStatus::Paid)
            ->where('payment_provider', WhishSubscriptionFulfillmentService::PROVIDER)
            ->whereHas('subscription', static fn ($query) => $query->where('therapist_id', $therapistUserId))
            ->first();
    }

    /** @return array<string, string> */
    public function props(Payment $payment, string $locale): array
    {
        $subscription = $payment->subscription;
        $therapist = $subscription->therapist;
        $change = EndDateChange::query()->where('payment_id', $payment->id)->first();
        $date = static fn (?Carbon $value): string => $value === null
            ? '—'
            : $value->copy()->locale($locale)->translatedFormat($locale === 'en' ? 'M j, Y' : 'j F Y');

        return [
            'receiptNumber' => (string) $payment->invoice_number,
            'therapistName' => trim($therapist->first_name.' '.$therapist->last_name),
            'planName' => (string) ($subscription->plan_json['name'] ?? $subscription->plan?->name ?? '—'),
            'months' => trans_choice('subscription.months', (int) $subscription->duration, ['count' => (int) $subscription->duration], $locale),
            'amount' => number_format((float) $payment->amount, 2).' '.$payment->currency,
            'paidOn' => $date($payment->paid_at),
            'reference' => (string) $payment->transaction_id,
            'oldEndDate' => $date($change?->old_ends_at),
            'newEndDate' => $date($change?->new_ends_at),
        ];
    }

    public function pdf(Payment $payment, string $locale): string
    {
        return $this->pdfRenderer->render('payment-receipt', [
            'logo' => ExportLogoHelper::logoDataUri(),
            ...$this->props($payment, $locale),
        ], $locale);
    }

    public static function fileName(Payment $payment): string
    {
        return 'receipt-'.$payment->invoice_number.'.pdf';
    }
}
