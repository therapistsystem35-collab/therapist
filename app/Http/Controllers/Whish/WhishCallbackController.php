<?php

declare(strict_types=1);

namespace App\Http\Controllers\Whish;

use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

final class WhishCallbackController extends Controller
{
    /**
     * Status checks one payment's callbacks may start per minute. The callbacks carry no signature, so
     * each one asks Whish again; anyone holding an externalId could otherwise drive those calls. Whish
     * itself calls once or twice, and the scheduled re-check catches anything skipped here.
     */
    private const int CHECKS_PER_PAYMENT_PER_MINUTE = 6;

    public function success(Request $request, WhishCheckoutService $checkout): Response
    {
        $externalId = trim((string) $request->query('externalId', ''));

        if (! $this->allowCheck($externalId)) {
            Log::info('whish.callback.success_throttled', ['external_id' => $externalId]);

            return response('OK', 200);
        }

        try {
            $checkout->handleSuccessCallback($externalId);
        } catch (Throwable $exception) {
            Log::warning('whish.callback.success_failed', [
                'external_id' => $externalId !== '' ? $externalId : null,
                'message' => $exception->getMessage(),
            ]);
        }

        return response('OK', 200);
    }

    public function failure(Request $request, WhishCheckoutService $checkout): Response
    {
        $externalId = trim((string) $request->query('externalId', ''));

        if (! $this->allowCheck($externalId)) {
            Log::info('whish.callback.failure_throttled', ['external_id' => $externalId]);

            return response('OK', 200);
        }

        try {
            $checkout->handleFailureCallback($externalId);
        } catch (Throwable $exception) {
            Log::warning('whish.callback.failure_failed', [
                'external_id' => $externalId !== '' ? $externalId : null,
                'message' => $exception->getMessage(),
            ]);
        }

        return response('OK', 200);
    }

    public function redirectSuccess(Request $request): RedirectResponse
    {
        $externalId = trim((string) $request->query('externalId', ''));
        $intent = $externalId !== ''
            ? WhishPaymentIntent::query()->where('external_id', $externalId)->first()
            : null;

        if ($intent?->purpose === WhishPaymentPurpose::AdminTest) {
            return redirect()
                ->to('/admin-dashboard/whish-pay')
                ->with('whish_flash', [
                    'type' => 'success',
                    'message' => 'Whish reported success for '.$externalId.'. Confirm status on this page if needed.',
                    'external_id' => $externalId,
                ]);
        }

        return redirect()
            ->to('/physio-dashboard/subscription')
            ->with('whish_flash', [
                'type' => 'success',
                'external_id' => $externalId,
            ]);
    }

    public function redirectFailure(Request $request): RedirectResponse
    {
        $externalId = trim((string) $request->query('externalId', ''));
        $intent = $externalId !== ''
            ? WhishPaymentIntent::query()->where('external_id', $externalId)->first()
            : null;

        if ($intent?->purpose === WhishPaymentPurpose::AdminTest) {
            return redirect()
                ->to('/admin-dashboard/whish-pay')
                ->with('whish_flash', [
                    'type' => 'error',
                    'message' => 'Whish payment attempt failed or was cancelled. The link may still be payable. Check the status below.',
                    'external_id' => $externalId,
                ]);
        }

        return redirect()
            ->to('/physio-dashboard/subscription')
            ->with('whish_flash', [
                'type' => 'error',
                'external_id' => $externalId,
            ]);
    }

    private function allowCheck(string $externalId): bool
    {
        if ($externalId === '') {
            return true;
        }

        $key = 'whish-callback:'.hash('sha256', $externalId);

        if (RateLimiter::tooManyAttempts($key, self::CHECKS_PER_PAYMENT_PER_MINUTE)) {
            return false;
        }

        RateLimiter::hit($key, 60);

        return true;
    }
}
