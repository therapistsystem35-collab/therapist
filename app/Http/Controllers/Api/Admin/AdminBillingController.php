<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Actions\UpdatePaymentAmountAction;
use App\Domains\Subscriptions\DTO\UpdatePaymentAmountData;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\PaymentRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Requests\AdminBillingRules;
use App\Domains\Subscriptions\Services\AdminBillingService;
use App\Http\Resources\Admin\Billing\PaymentRowResource;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Admin billing summary and the payments table.
 */
final class AdminBillingController
{
    private const int PER_PAGE = 25;

    public function index(Request $request, AdminBillingService $billing, SubscriptionPlanRepository $plans): JsonResponse
    {
        Gate::authorize('viewAny', SubscriptionPlan::class);
        $validated = $request->validate(AdminBillingRules::list());

        $plan = (string) ($validated['plan'] ?? 'all');
        $paginator = $billing->paginateAll([
            'status' => (string) ($validated['status'] ?? 'all'),
            'order' => ($validated['order'] ?? 'newest') === 'oldest' ? 'oldest' : 'newest',
            'search' => trim((string) ($validated['search'] ?? '')),
            'plan_id' => $plan === '' || $plan === 'all' ? 'all' : (string) EncryptedId::decode($plan),
        ], self::PER_PAGE, (int) ($validated['page'] ?? 1));

        return PaymentRowResource::collection(collect($paginator->items()))
            ->additional([
                'stats' => PaymentRowResource::stats($billing->statsGlobal()),
                'meta' => PaymentRowResource::meta($paginator, $billing->countAll()),
                'plans' => PaymentRowResource::planOptions($plans->listAll()),
            ])
            ->response();
    }

    public function updateAmount(Request $request, string $payment, PaymentRepository $payments, UpdatePaymentAmountAction $action): JsonResponse
    {
        $record = $payments->findById(EncryptedId::decode($payment));
        Gate::authorize('update', $record);

        $validated = $request->validate(AdminBillingRules::amount(), AdminBillingRules::amountMessages());

        $action->execute(new UpdatePaymentAmountData(
            paymentId: (int) $record->id,
            amount: (float) $validated['amount'],
        ));

        return MutationResultResource::updated();
    }
}
