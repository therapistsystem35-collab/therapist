<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Mail;

use App\Core\Mail\ReactMailable;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Services\PaymentReceiptService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Envelope;

/** Payment confirmation with the receipt PDF attached. Queued, so a mail or renderer outage is retried. */
final class SubscriptionReceiptMail extends ReactMailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 3600];
    }

    public function __construct(public readonly int $paymentId, string $locale)
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('subscription.receipt_subject', [], $this->locale));
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $payment = $this->payment();

        return [
            Attachment::fromData(
                fn (): string => app(PaymentReceiptService::class)->pdf($payment, $this->mailLocale()),
                PaymentReceiptService::fileName($payment),
            )->withMime('application/pdf'),
        ];
    }

    protected function template(): string
    {
        return 'subscription-receipt';
    }

    /** @return array<string, string> */
    protected function props(): array
    {
        return app(PaymentReceiptService::class)->props($this->payment(), $this->mailLocale());
    }

    private function payment(): Payment
    {
        return Payment::query()->findOrFail($this->paymentId);
    }
}
