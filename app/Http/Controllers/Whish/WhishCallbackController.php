<?php

declare(strict_types=1);

namespace App\Http\Controllers\Whish;

use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\Contracts\IWhishCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Throwable;

final class WhishCallbackController extends Controller
{
    public function success(Request $request, IWhishCheckoutService $checkout): Response
    {
        $externalId = trim((string) $request->query('externalId', ''));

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

    public function failure(Request $request, IWhishCheckoutService $checkout): Response
    {
        $externalId = trim((string) $request->query('externalId', ''));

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
                'message' => 'Payment received. Your plan will activate once Whish confirms (usually a few seconds). Refresh if it is not active yet.',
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
                    'message' => 'Whish payment attempt failed or was cancelled. The link may still be payable — check status below.',
                    'external_id' => $externalId,
                ]);
        }

        return redirect()
            ->to('/physio-dashboard/subscription')
            ->with('whish_flash', [
                'type' => 'error',
                'message' => 'Payment was not completed. You can try again from the subscription page.',
                'external_id' => $externalId,
            ]);
    }
}
