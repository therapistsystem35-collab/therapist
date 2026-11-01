<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Actions\UpdatePaymentAmountAction;
use App\Domains\Subscriptions\DTO\UpdatePaymentAmountData;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\PaymentRepository;
use App\Domains\Subscriptions\Services\AdminBillingService;
use App\Domains\Subscriptions\Support\PaymentTableRowFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Admin billing summary and the payments table.
 */
final class AdminBillingController
{
    private const int PER_PAGE = 25;

    public function index(Request $request, AdminBillingService $billing): JsonResponse
    {
        Gate::authorize('viewAny', SubscriptionPlan::class);
        $validated = $request->validate([
            'search' => ['sometimes', 'string', 'max:200'],
            'status' => ['sometimes', 'string', 'in:all,paid,failed,pending,overdue,refunded'],
            'plan' => ['sometimes', 'string'],
            'order' => ['sometimes', 'string', 'in:newest,oldest'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $plan = (string) ($validated['plan'] ?? 'all');
        $paginator = $billing->paginateAll([
            'status' => (string) ($validated['status'] ?? 'all'),
            'order' => ($validated['order'] ?? 'newest') === 'oldest' ? 'oldest' : 'newest',
            'search' => trim((string) ($validated['search'] ?? '')),
            'plan_id' => $plan === '' || $plan === 'all' ? 'all' : (string) EncryptedId::decode($plan),
        ], self::PER_PAGE, (int) ($validated['page'] ?? 1));
        $stats = $billing->statsGlobal();

        return response()->json([
            'data' => collect($paginator->items())->map(fn (array $row): array => $this->paymentRow($row))->values()->all(),
            'stats' => [
                'total_paid_formatted' => PaymentTableRowFormatter::formatMoney((float) $stats['total_paid']),
                'paid_count' => (int) $stats['paid_count'],
                'failed_count' => (int) $stats['failed_count'],
                'outstanding_count' => (int) $stats['outstanding_count'],
            ],
            'meta' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'has_more' => $paginator->hasMorePages(),
                'unfiltered' => $billing->countAll(),
            ],
            'plans' => SubscriptionPlan::query()->orderBy('name')->get(['id', 'name'])->map(static fn (SubscriptionPlan $item): array => [
                'id' => EncryptedId::encode((int) $item->id),
                'name' => (string) $item->name,
            ])->values()->all(),
        ]);
    }

    public function updateAmount(Request $request, string $payment, PaymentRepository $payments, UpdatePaymentAmountAction $action): JsonResponse
    {
        $record = $payments->findById(EncryptedId::decode($payment));
        Gate::authorize('update', $record);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
        ], [
            'amount.required' => 'Enter a payment amount.',
            'amount.numeric' => 'Amount must be a number.',
            'amount.min' => 'Amount cannot be negative.',
            'amount.max' => 'Amount is too large.',
            'amount.decimal' => 'Amount can have at most two decimal places.',
        ]);

        $action->execute(new UpdatePaymentAmountData(
            paymentId: (int) $record->id,
            amount: (float) $validated['amount'],
        ));

        return response()->json(['data' => ['updated' => true]]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function paymentRow(array $row): array
    {
        $id = (int) $row['id'];
        $profileId = $row['therapist_profile_id'] ?? null;
        unset($row['id'], $row['therapist_profile_id']);
        $row['id'] = EncryptedId::encode($id);
        $row['therapist_id'] = $profileId !== null ? EncryptedId::encode((int) $profileId) : null;

        return $row;
    }
}
