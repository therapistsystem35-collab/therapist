<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Services;

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Subscriptions\Whish\DTO\StartWhishCheckoutData;
use App\Domains\Subscriptions\Whish\DTO\WhishCheckoutResult;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Exceptions\PaymentInProgressException;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Repositories\WhishPaymentIntentRepository;
use App\Domains\Subscriptions\Whish\Support\WhishUrlBuilder;
use App\Domains\Subscriptions\Whish\WhishPayClient;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class WhishCheckoutService
{
    /** How long an open subscription link is reused or blocks another purchase. */
    private const int OPEN_LINK_MINUTES = 60;

    /** How far back a confirmation whose email never reached the queue is retried. */
    private const int RESEND_DAYS = 7;

    public function __construct(
        private readonly WhishPayClient $client,
        private readonly WhishSubscriptionFulfillmentService $fulfillmentService,
        private readonly WhishPaymentIntentRepository $intents,
        private readonly WhishPaymentNotifier $notifier,
    ) {}

    /**
     * Settles the therapist's open links before a new one is made, so one period cannot be paid twice.
     * Returns the link to reuse for the same purchase, or null when a new one may be created.
     * The caller holds the per-therapist checkout lock.
     *
     * @throws DomainException when an open link turns out paid
     * @throws PaymentInProgressException when a recent link for another purchase is open
     */
    public function reusableCollectUrl(int $userId, int $planId, int $durationMonths, float $amount): ?string
    {
        $open = $this->intents->openSubscriptionIntentsFor($userId);

        foreach ($open as $intent) {
            try {
                $status = $this->reconcileAndMaybeFulfill($intent, fromCallback: 'checkout')->status;
            } catch (DomainException) {
                // Only fulfilment throws here: the money arrived.
                $status = WhishPaymentIntentStatus::Error;
            }

            if ($status === WhishPaymentIntentStatus::Success) {
                throw new DomainException(__('subscription.payment_just_confirmed'));
            }

            if ($status === WhishPaymentIntentStatus::Error) {
                throw new DomainException(__('subscription.payment_received_not_applied'));
            }
        }

        $open = $open
            ->map(static fn (WhishPaymentIntent $intent): WhishPaymentIntent => $intent->refresh())
            ->filter(static fn (WhishPaymentIntent $intent): bool => $intent->status !== WhishPaymentIntentStatus::Failed);

        $recent = $open->filter(fn (WhishPaymentIntent $intent): bool => filled($intent->collect_url)
            && $intent->created_at->gt(now()->subMinutes(self::OPEN_LINK_MINUTES))
            // A link from before an admin assigned a plan would be refused once paid.
            && ! $this->intents->planAssignedByAdminSince($intent));

        $same = $recent->first(static fn (WhishPaymentIntent $intent): bool => (int) ($intent->context['plan_id'] ?? 0) === $planId
            && (int) ($intent->context['duration_months'] ?? 0) === $durationMonths
            && round((float) $intent->amount, 2) === round($amount, 2));

        if ($same !== null) {
            return (string) $same->collect_url;
        }

        if ($recent->isNotEmpty()) {
            throw new PaymentInProgressException(__('subscription.payment_in_progress'), (string) $recent->first()->collect_url);
        }

        // Status stays, so the scheduled re-check still sees a late payment.
        foreach ($open as $intent) {
            $intent->forceFill(['context' => [...($intent->context ?? []), 'superseded_at' => now()->toIso8601String()]])->save();
            $intent->appendEvent('checkout.superseded', []);
        }

        return null;
    }

    /**
     * Re-checks unconfirmed subscription payments, superseded ones included: every run in the first week,
     * then once a day, and a last time when the link is a month old.
     *
     * @return array{checked: int, failed: int}
     */
    public function recheckPendingSubscriptions(): array
    {
        $everyRunSince = now()->subDays((int) config('subscriptions.whish_recheck_every_run_days'));
        $giveUpAt = now()->subDays((int) config('subscriptions.whish_recheck_daily_until_days'));
        $checked = 0;
        $failed = 0;

        foreach ($this->intents->allUnconfirmedSubscriptionIntents() as $intent) {
            // Money Whish already confirmed is retried however old it is.
            $paid = isset(($intent->context ?? [])['paid_confirmed_at']);
            $final = ! $paid && $intent->created_at->lte($giveUpAt);
            $daily = ! $paid && ! $final && $intent->created_at->lt($everyRunSince);

            if ($daily && isset($intent->context['checked_at']) && Carbon::parse($intent->context['checked_at'])->gt(now()->subDay())) {
                continue;
            }

            $checked++;
            $answer = null;

            try {
                $answer = $this->reconcileAndMaybeFulfill($intent, fromCallback: 'scheduled')->context['last_collect_status'] ?? null;
            } catch (Throwable $exception) {
                $failed++;
                Log::warning('whish.recheck.failed', [
                    'external_id' => $intent->external_id,
                    'message' => $exception->getMessage(),
                ]);
            }

            $intent->refresh();

            // A provider/network error during the callback must not silently wait until the
            // 30-day sweep. The scheduled job is the recovery path and alerts admins once if
            // its own status lookup still fails; the intent remains eligible for later retry.
            $lastCollectStatus = ($intent->context ?? [])['last_collect_status'] ?? null;
            $statusCouldNotBeVerified = ($lastCollectStatus === null && $intent->last_error !== null)
                || ($lastCollectStatus !== null && ! in_array($lastCollectStatus, ['success', 'failed', 'pending'], true));
            if ($statusCouldNotBeVerified && ! isset(($intent->context ?? [])['needs_review'])) {
                $this->notifier->raiseAdminTask($intent, WhishPaymentNotifier::STATUS_UNKNOWN);
                $intent->refresh();
            }

            if (! in_array($intent->status, [WhishPaymentIntentStatus::Created, WhishPaymentIntentStatus::Pending], true)) {
                continue;
            }

            if ($final && ! isset(($intent->context ?? [])['paid_confirmed_at'])) {
                $this->closeLostLink($intent, $answer);
            } elseif ($daily) {
                $intent->forceFill(['context' => [...($intent->context ?? []), 'checked_at' => now()->toIso8601String()]])->save();
            }
        }

        return ['checked' => $checked, 'failed' => $failed];
    }

    /** The last check: unpaid closes quietly; a status nobody can tell goes to an admin. */
    private function closeLostLink(WhishPaymentIntent $intent, ?string $answer): void
    {
        if ($answer === 'pending') {
            $intent->forceFill(['status' => WhishPaymentIntentStatus::Failed, 'last_error' => 'Closed: still unpaid when the re-checks ended.'])->save();
            $intent->appendEvent('recheck.closed_unpaid', []);

            return;
        }

        $intent->forceFill(['status' => WhishPaymentIntentStatus::Error, 'last_error' => 'Payment status could not be determined when the re-checks ended.'])->save();
        $intent->appendEvent('recheck.status_unknown', []);
        $this->notifier->raiseAdminTask($intent, WhishPaymentNotifier::STATUS_UNKNOWN);
    }

    public function startCheckout(StartWhishCheckoutData $data): WhishCheckoutResult
    {
        if (! $this->client->isConfigured()) {
            throw new DomainException('Whish Pay is not enabled or credentials are missing.');
        }

        $purpose = WhishPaymentPurpose::tryFrom($data->purpose);
        if ($purpose === null) {
            throw new DomainException('Invalid Whish checkout purpose.');
        }

        $amount = round($data->amount, 2);
        if ($amount < 1.0) {
            throw new DomainException('Whish USD payments require a minimum of 1.00.');
        }

        $externalId = 'tl_'.str_replace('-', '', (string) Str::uuid());
        $currency = strtoupper($data->currency);

        $intent = WhishPaymentIntent::query()->create([
            'external_id' => $externalId,
            'purpose' => $purpose,
            'amount' => $amount,
            'currency' => $currency,
            'status' => WhishPaymentIntentStatus::Created,
            'initiated_by_user_id' => $data->initiatedByUserId,
            'context' => $data->context,
            'event_log' => [],
        ]);

        $intent->appendEvent('checkout.started', [
            'purpose' => $purpose->value,
            'amount' => $amount,
            'currency' => $currency,
        ]);

        $amountString = number_format($amount, 2, '.', '');

        $result = $this->client->createPayment([
            'amount' => $amountString,
            'currency' => $currency,
            'invoice' => $data->invoice,
            'externalId' => $externalId,
            'successCallbackUrl' => WhishUrlBuilder::successCallbackUrl($externalId),
            'failureCallbackUrl' => WhishUrlBuilder::failureCallbackUrl($externalId),
            'successRedirectUrl' => WhishUrlBuilder::successRedirectUrl($externalId),
            'failureRedirectUrl' => WhishUrlBuilder::failureRedirectUrl($externalId),
        ]);

        $intent->forceFill([
            'provider_response' => $result->raw !== [] ? $result->raw : ['http_error' => $result->httpError],
        ])->save();

        if (! $result->ok) {
            $error = $result->errorSummary();
            $intent->forceFill([
                'status' => WhishPaymentIntentStatus::Error,
                'last_error' => $error,
            ])->save();
            $intent->appendEvent('checkout.create_failed', [
                'error' => $error,
                'code' => $result->code,
            ]);

            throw new DomainException($error);
        }

        $collectUrl = is_array($result->data) ? (string) ($result->data['collectUrl'] ?? '') : '';
        if ($collectUrl === '') {
            $error = 'Whish did not return a collectUrl.';
            $intent->forceFill([
                'status' => WhishPaymentIntentStatus::Error,
                'last_error' => $error,
            ])->save();
            $intent->appendEvent('checkout.missing_collect_url', []);

            throw new DomainException($error);
        }

        $intent->forceFill([
            'status' => WhishPaymentIntentStatus::Pending,
            'collect_url' => $collectUrl,
            'last_error' => null,
        ])->save();
        $intent->appendEvent('checkout.collect_url_ready', [
            'collect_url' => $collectUrl,
        ]);

        return new WhishCheckoutResult(
            intent: $intent->fresh() ?? $intent,
            collectUrl: $collectUrl,
        );
    }

    /** Confirmations of the last 7 days whose email never reached the queue. */
    public function resendUnsentConfirmations(): int
    {
        $intents = $this->intents->confirmedSubscriptionIntentsWithoutReceiptSince(now()->subDays(self::RESEND_DAYS));

        foreach ($intents as $intent) {
            app(WhishPaymentNotifier::class)->confirm($intent);
        }

        return $intents->count();
    }

    public function handleSuccessCallback(string $externalId): WhishPaymentIntent
    {
        $intent = $this->findIntentOrFail($externalId);
        $intent->appendEvent('callback.success_received', []);

        return $this->reconcileAndMaybeFulfill($intent, fromCallback: 'success');
    }

    public function handleFailureCallback(string $externalId): WhishPaymentIntent
    {
        $intent = $this->findIntentOrFail($externalId);
        $intent->appendEvent('callback.failure_received', [
            'note' => 'Attempt failed; link may still be payable until expiry.',
        ]);

        // A late or forged failure never rewrites a payment Whish already confirmed.
        if ($intent->status === WhishPaymentIntentStatus::Success || isset(($intent->context ?? [])['paid_confirmed_at'])) {
            return $intent;
        }

        try {
            $statusResult = $this->client->getPaymentStatus($intent->external_id, (string) $intent->currency);
            $intent->forceFill([
                'provider_response' => $statusResult->raw !== [] ? $statusResult->raw : $intent->provider_response,
            ])->save();

            if ($statusResult->ok && is_array($statusResult->data)) {
                $collectStatus = (string) ($statusResult->data['collectStatus'] ?? '');
                $intent->appendEvent('callback.failure_status_checked', [
                    'collectStatus' => $collectStatus,
                ]);

                if ($collectStatus === 'failed') {
                    $intent->forceFill([
                        'status' => WhishPaymentIntentStatus::Failed,
                        'last_error' => 'Whish collectStatus=failed (link expired unpaid).',
                    ])->save();
                }
            } else {
                $intent->forceFill([
                    'last_error' => $statusResult->errorSummary(),
                ])->save();
                $intent->appendEvent('callback.failure_status_error', [
                    'error' => $statusResult->errorSummary(),
                ]);
            }
        } catch (Throwable $exception) {
            $intent->forceFill([
                'last_error' => $exception->getMessage(),
            ])->save();
            $intent->appendEvent('callback.failure_exception', [
                'error' => $exception->getMessage(),
            ]);
            // Kept on the intent above, and raised here too so it reaches System Errors like the success path does.
            SystemErrorReporter::report('whish.callback.failure_status_check_failed', 'warning', [
                'intent_id' => (int) $intent->id,
                'external_id' => (string) $intent->external_id,
            ], $exception);
        }

        return $intent->fresh() ?? $intent;
    }

    public function refreshStatus(string $externalId): WhishPaymentIntent
    {
        $intent = $this->findIntentOrFail($externalId);
        $intent->appendEvent('status.refresh_requested', []);

        return $this->reconcileAndMaybeFulfill($intent, fromCallback: 'manual_refresh');
    }

    /** An admin task that activation can still be tried for: money reported, no days given. */
    public function canApplyNow(WhishPaymentIntent $intent): bool
    {
        return $intent->purpose === WhishPaymentPurpose::Subscription
            && $intent->status !== WhishPaymentIntentStatus::Success
            && isset(($intent->context ?? [])['needs_review']);
    }

    /**
     * The admin's retry of a payment that could not activate: Whish is asked again and every rule of a
     * normal activation applies. It can succeed once.
     *
     * @throws DomainException with the reason it still cannot be applied
     */
    public function applyNow(string $externalId): WhishPaymentIntent
    {
        $intent = $this->findIntentOrFail($externalId);

        if (! $this->canApplyNow($intent)) {
            throw new DomainException(__('subscription.apply_not_possible'));
        }

        $intent->appendEvent('apply_now.requested', ['admin_id' => auth()->id()]);
        $result = $this->reconcileAndMaybeFulfill($intent, fromCallback: 'manual_refresh');

        if ($result->status === WhishPaymentIntentStatus::Success) {
            return $result;
        }

        // Still a task for a person, so it does not go back into the re-check loop.
        $reason = (string) ($result->last_error ?: __('subscription.apply_not_paid'));
        $result->forceFill(['status' => WhishPaymentIntentStatus::Error, 'last_error' => $reason])->save();

        throw new DomainException($reason);
    }

    private function reconcileAndMaybeFulfill(WhishPaymentIntent $intent, string $fromCallback): WhishPaymentIntent
    {
        if ($intent->status === WhishPaymentIntentStatus::Success) {
            $intent->appendEvent('reconcile.already_success', ['source' => $fromCallback]);

            return $intent;
        }

        $statusResult = $this->client->getPaymentStatus($intent->external_id, (string) $intent->currency);
        $intent->forceFill([
            'provider_response' => $statusResult->raw !== [] ? $statusResult->raw : $intent->provider_response,
        ])->save();

        if (! $statusResult->ok) {
            $error = $statusResult->errorSummary();
            $intent->forceFill(['last_error' => $error, 'context' => [...($intent->context ?? []), 'last_collect_status' => null]])->save();
            // The scheduled re-check logs only news, or the event log grows every ten minutes.
            if ($fromCallback !== 'scheduled') {
                $intent->appendEvent('reconcile.status_failed', [
                    'source' => $fromCallback,
                    'error' => $error,
                    'code' => $statusResult->code,
                ]);
            }

            if ($fromCallback === 'manual_refresh') {
                throw new DomainException($error);
            }

            return $intent->fresh() ?? $intent;
        }

        $collectStatus = is_array($statusResult->data)
            ? (string) ($statusResult->data['collectStatus'] ?? '')
            : '';
        $payerPhone = is_array($statusResult->data)
            ? (isset($statusResult->data['payerPhoneNumber']) ? (string) $statusResult->data['payerPhoneNumber'] : null)
            : null;

        if ($fromCallback !== 'scheduled' || in_array($collectStatus, ['success', 'failed'], true)) {
            $intent->appendEvent('reconcile.status_ok', [
                'source' => $fromCallback,
                'collectStatus' => $collectStatus,
                'payerPhoneNumber' => $payerPhone,
            ]);
        }

        $intent->forceFill(['context' => [...($intent->context ?? []), 'last_collect_status' => $collectStatus === '' ? null : $collectStatus]])->save();

        if ($payerPhone !== null && $payerPhone !== '') {
            $intent->forceFill(['payer_phone' => $payerPhone])->save();
        }

        if ($collectStatus === 'success') {
            $answer = is_array($statusResult->data) ? $statusResult->data : [];
            $mismatch = $this->amountMismatch($intent, $answer);
            // Verified only when Whish states both and they match; otherwise the admin is shown it is not.
            $verified = $mismatch === null && isset($answer['amount'], $answer['currency']);
            $intent->forceFill(['context' => [...($intent->context ?? []), 'amount_verified' => $verified, 'paid_confirmed_at' => ($intent->context ?? [])['paid_confirmed_at'] ?? now()->toIso8601String()]])->save();

            if (! $verified && (bool) config('subscriptions.whish_require_amount_currency', true)) {
                $reason = $mismatch ?? 'Whish confirmed payment but omitted amount and/or currency.';
                $intent->forceFill(['status' => WhishPaymentIntentStatus::Error, 'last_error' => $reason])->save();
                $intent->appendEvent('reconcile.amount_unverified', ['detail' => $reason]);
                $this->notifier->tellOnce($intent, WhishPaymentNotifier::AMOUNT_UNVERIFIED);

                return $intent->fresh() ?? $intent;
            }

            if ($mismatch !== null) {
                $intent->forceFill(['status' => WhishPaymentIntentStatus::Error, 'last_error' => $mismatch])->save();
                $intent->appendEvent('reconcile.amount_mismatch', ['detail' => $mismatch]);
                $this->notifier->tellOnce($intent, WhishPaymentNotifier::ACTIVATION_FAILED);

                return $intent->fresh() ?? $intent;
            }

            return $this->fulfillSuccessfulIntent($intent);
        }

        if ($collectStatus === 'failed') {
            $intent->forceFill([
                'status' => WhishPaymentIntentStatus::Failed,
                'last_error' => 'Whish collectStatus=failed.',
            ])->save();
            $intent->appendEvent('reconcile.marked_failed', []);

            return $intent->fresh() ?? $intent;
        }

        // pending / unknown / refunded — keep pending for payable links
        if ($intent->status !== WhishPaymentIntentStatus::Pending) {
            $intent->forceFill(['status' => WhishPaymentIntentStatus::Pending])->save();
        }

        return $intent->fresh() ?? $intent;
    }

    private function fulfillSuccessfulIntent(WhishPaymentIntent $intent): WhishPaymentIntent
    {
        try {
            if ($intent->purpose === WhishPaymentPurpose::Subscription) {
                return $this->fulfillmentService->fulfillSubscriptionIntent($intent);
            }

            // Admin $1 test — no subscription
            $intent->forceFill([
                'status' => WhishPaymentIntentStatus::Success,
                'last_error' => null,
            ])->save();
            $intent->appendEvent('admin_test.fulfilled', [
                'amount' => $intent->amount,
            ]);

            return $intent->fresh() ?? $intent;
        } catch (Throwable $exception) {
            // A concurrent fulfilment (or a failure after the commit) must not undo a success.
            $current = $intent->fresh();
            if ($current?->status === WhishPaymentIntentStatus::Success) {
                return $current;
            }

            // A refusal (plan off, limits) needs a person. Anything else is temporary: the intent
            // stays pending and the scheduled re-check activates it.
            $intent->forceFill([
                'status' => $exception instanceof DomainException ? WhishPaymentIntentStatus::Error : WhishPaymentIntentStatus::Pending,
                'last_error' => $exception->getMessage(),
            ])->save();
            $intent->appendEvent('fulfill.exception', [
                'error' => $exception->getMessage(),
            ]);

            if ($intent->purpose === WhishPaymentPurpose::Subscription) {
                $this->notifier->tellOnce($intent, WhishPaymentNotifier::ACTIVATION_FAILED);
            }

            throw $exception instanceof DomainException
                ? $exception
                : new DomainException('Fulfillment failed: '.$exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Whish's status answer normally carries no amount; when it does, it must match what was asked.
     *
     * @param  array<string, mixed>  $data
     */
    private function amountMismatch(WhishPaymentIntent $intent, array $data): ?string
    {
        if (isset($data['amount']) && round((float) $data['amount'], 2) !== round((float) $intent->amount, 2)) {
            return "Whish reports amount {$data['amount']}, expected {$intent->amount}.";
        }

        if (isset($data['currency']) && strcasecmp((string) $data['currency'], (string) $intent->currency) !== 0) {
            return "Whish reports currency {$data['currency']}, expected {$intent->currency}.";
        }

        return null;
    }

    private function findIntentOrFail(string $externalId): WhishPaymentIntent
    {
        $externalId = trim($externalId);
        if ($externalId === '') {
            throw new DomainException('Missing externalId.');
        }

        $intent = WhishPaymentIntent::query()->where('external_id', $externalId)->first();
        if ($intent === null) {
            throw new DomainException('Unknown Whish payment reference.');
        }

        return $intent;
    }
}
