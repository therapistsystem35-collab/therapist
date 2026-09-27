<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Services;

use App\Domains\Subscriptions\Whish\DTOs\StartWhishCheckoutData;
use App\Domains\Subscriptions\Whish\DTOs\WhishCheckoutResult;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\Contracts\IWhishCheckoutService;
use App\Domains\Subscriptions\Whish\Support\WhishUrlBuilder;
use App\Domains\Subscriptions\Whish\WhishPayClient;
use DomainException;
use Illuminate\Support\Str;
use Throwable;

final class WhishCheckoutService implements IWhishCheckoutService
{
    public function __construct(
        private readonly WhishPayClient $client,
        private readonly WhishSubscriptionFulfillmentService $fulfillmentService,
    ) {}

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
        }

        return $intent->fresh() ?? $intent;
    }

    public function refreshStatus(string $externalId): WhishPaymentIntent
    {
        $intent = $this->findIntentOrFail($externalId);
        $intent->appendEvent('status.refresh_requested', []);

        return $this->reconcileAndMaybeFulfill($intent, fromCallback: 'manual_refresh');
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
            $intent->forceFill(['last_error' => $error])->save();
            $intent->appendEvent('reconcile.status_failed', [
                'source' => $fromCallback,
                'error' => $error,
                'code' => $statusResult->code,
            ]);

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

        $intent->appendEvent('reconcile.status_ok', [
            'source' => $fromCallback,
            'collectStatus' => $collectStatus,
            'payerPhoneNumber' => $payerPhone,
        ]);

        if ($payerPhone !== null && $payerPhone !== '') {
            $intent->forceFill(['payer_phone' => $payerPhone])->save();
        }

        if ($collectStatus === 'success') {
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
            $intent->forceFill([
                'status' => WhishPaymentIntentStatus::Error,
                'last_error' => $exception->getMessage(),
            ])->save();
            $intent->appendEvent('fulfill.exception', [
                'error' => $exception->getMessage(),
            ]);

            throw $exception instanceof DomainException
                ? $exception
                : new DomainException('Fulfillment failed: '.$exception->getMessage(), 0, $exception);
        }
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
