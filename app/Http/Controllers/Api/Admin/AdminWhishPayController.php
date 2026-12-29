<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Subscriptions\Requests\AdminWhishPayRules;
use App\Domains\Subscriptions\Whish\DTO\StartWhishCheckoutData;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Repositories\WhishPaymentIntentRepository;
use App\Domains\Subscriptions\Whish\Services\WhishCheckoutService;
use App\Http\Controllers\Api\Admin\Support\AdminRecords;
use App\Http\Data\Admin\Billing\WhishPayPageData;
use App\Http\Resources\MutationResultResource;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Admin Whish Pay test checkout. The $1 charge and status check use WhishCheckoutService.
 * Channel and secret are never returned.
 */
final class AdminWhishPayController
{
    private const int RECENT_INTENTS = 15;

    public function show(Request $request, WhishPaymentIntentRepository $intents): JsonResponse
    {
        AdminRecords::admin();
        $validated = $request->validate(AdminWhishPayRules::show());

        $flash = $this->pullFlash();
        $requested = trim((string) ($validated['external_id'] ?? ''));
        if ($requested === '' && is_array($flash) && isset($flash['external_id'])) {
            $requested = trim((string) $flash['external_id']);
        }

        $selected = $requested !== '' ? $intents->findByExternalId($requested) : $intents->latest();

        return new JsonResponse(['data' => WhishPayPageData::forPage($intents->recent(self::RECENT_INTENTS), $selected, $flash, $intents->needingReview())]);
    }

    /**
     * A failed start answers 422 on `checkout`; the intent it recorded is the newest one.
     */
    public function testCheckout(WhishCheckoutService $checkout): JsonResponse
    {
        $admin = AdminRecords::admin();

        try {
            $result = $checkout->startCheckout(new StartWhishCheckoutData(
                purpose: WhishPaymentPurpose::AdminTest->value,
                amount: 1.0,
                currency: (string) config('services.whish.currency', 'USD'),
                invoice: 'TheraLink admin Whish $1 test',
                initiatedByUserId: (int) $admin->id,
                context: [
                    'source' => 'admin_whish_pay_page',
                ],
            ));
        } catch (Throwable $exception) {
            $this->reportUnexpected($exception);

            throw ValidationException::withMessages(['checkout' => $exception->getMessage()]);
        }

        return MutationResultResource::of([
            'external_id' => (string) $result->intent->external_id,
            'collect_url' => $result->collectUrl,
        ]);
    }

    public function refresh(string $externalId, WhishCheckoutService $checkout): JsonResponse
    {
        AdminRecords::admin();
        $externalId = trim($externalId);

        if ($externalId === '') {
            throw ValidationException::withMessages(['external_id' => 'Select an intent first.']);
        }

        try {
            $intent = $checkout->refreshStatus($externalId);
        } catch (Throwable $exception) {
            $this->reportUnexpected($exception);

            throw ValidationException::withMessages(['external_id' => $exception->getMessage()]);
        }

        return MutationResultResource::of([
            'external_id' => (string) $intent->external_id,
            'status' => $intent->status->value,
        ]);
    }

    public function apply(string $externalId, WhishCheckoutService $checkout): JsonResponse
    {
        AdminRecords::admin();

        try {
            $intent = $checkout->applyNow($externalId);
        } catch (Throwable $exception) {
            $this->reportUnexpected($exception);

            throw ValidationException::withMessages(['external_id' => $exception->getMessage()]);
        }

        return MutationResultResource::of([
            'external_id' => (string) $intent->external_id,
            'status' => $intent->status->value,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pullFlash(): ?array
    {
        $stored = session()->pull('whish_admin_flash');
        if (is_array($stored)) {
            return $stored;
        }

        $flash = session('whish_flash');

        return is_array($flash) ? $flash : null;
    }

    /** A DomainException is Whish's own refusal; anything else is a failure worth a system error. */
    private function reportUnexpected(Throwable $exception): void
    {
        if (! $exception instanceof DomainException) {
            report($exception);
        }
    }
}
