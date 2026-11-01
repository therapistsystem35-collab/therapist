<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Addons\Actions\UpdateAddonCatalogAction;
use App\Domains\Subscriptions\Addons\DTO\UpdateAddonCatalogData;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Addons\Repositories\AddonCatalogRepository;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\ListSubscriptionPlansData;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFieldGuard;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Admin subscription plans and the public view-mode preview.
 */
final class AdminSubscriptionPlanController
{
    public function index(Request $request, SubscriptionPlanRepository $plans, AddonCatalogRepository $addons): JsonResponse
    {
        Gate::authorize('viewAny', SubscriptionPlan::class);
        $validated = $request->validate([
            'status' => ['sometimes', 'string', 'in:all,active,inactive'],
            'billing' => ['sometimes', 'string', 'in:all,1,12'],
        ]);
        $status = (string) ($validated['status'] ?? 'all');
        $billing = (string) ($validated['billing'] ?? 'all');

        $rows = $plans->listFiltered(new ListSubscriptionPlansData(
            isActive: match ($status) {
                'active' => true,
                'inactive' => false,
                default => null,
            },
            billingMonths: in_array($billing, ['1', '12'], true) ? (int) $billing : null,
        ));

        return response()->json([
            'data' => $rows->map(fn (SubscriptionPlan $plan): array => $this->planCard($plan))->values()->all(),
            'meta' => ['has_any' => $plans->listAll(null)->isNotEmpty()],
            'addons' => $addons->listAll()->map(fn (AddonCatalog $addon): array => $this->addonCard($addon))->values()->all(),
        ]);
    }

    public function preview(SubscriptionPlanPreviewService $preview): JsonResponse
    {
        Gate::authorize('viewAny', SubscriptionPlan::class);
        $payload = $preview->buildPreviewPayload(activeOnly: true);
        $payload['plans'] = array_map(static function (array $plan): array {
            $plan['id'] = EncryptedId::encode((int) $plan['id']);

            return $plan;
        }, $payload['plans']);

        return response()->json(['data' => $payload]);
    }

    public function store(Request $request, SubscriptionPlanService $plans): JsonResponse
    {
        Gate::authorize('create', SubscriptionPlan::class);
        $payload = $this->validatedPlan($request);
        $created = $plans->createPlan(CreateSubscriptionPlanDTO::fromArray($payload));

        return response()->json(['data' => ['id' => EncryptedId::encode((int) $created->id)]], 201);
    }

    public function update(Request $request, string $plan, SubscriptionPlanRepository $plans, SubscriptionPlanService $service): JsonResponse
    {
        $record = $plans->find(EncryptedId::decode($plan));
        abort_if($record === null, 404);
        Gate::authorize('update', $record);
        $payload = $this->validatedPlan($request, (int) $record->id);
        $service->updatePlan((int) $record->id, UpdateSubscriptionPlanDTO::fromArray($payload));

        return response()->json(['data' => ['updated' => true]]);
    }

    public function updateAddon(Request $request, string $addon, UpdateAddonCatalogAction $action): JsonResponse
    {
        $record = AddonCatalog::query()->find(EncryptedId::decode($addon));
        abort_if($record === null, 404);
        Gate::authorize('update', $record);
        $constraints = SubscriptionPlanFormMapper::planFieldConstraints();
        $validated = $request->validate([
            'price' => ['required', 'numeric', 'min:'.$constraints['price_min'], 'lt:'.$constraints['price_lt']],
            'is_active' => ['boolean'],
        ]);

        $action->execute(new UpdateAddonCatalogData(
            catalogId: (int) $record->id,
            price: (float) $validated['price'],
            isActive: (bool) ($validated['is_active'] ?? true),
        ));

        return response()->json(['data' => ['updated' => true]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function planCard(SubscriptionPlan $plan): array
    {
        $row = SubscriptionPlanFormMapper::planToRowPayload($plan);
        $amount = (float) $plan->price;

        return [
            'id' => EncryptedId::encode((int) $plan->id),
            'name' => $row['name'],
            'desc' => $row['desc'] !== '' ? $row['desc'] : 'Subscription tier',
            'price_label' => '$'.($amount === floor($amount) ? number_format($amount, 0) : number_format($amount, 2)),
            'storage_label' => $this->storageLabel((int) $plan->max_storage_mb),
            'max_patients' => (int) $plan->max_patients,
            'is_active' => (bool) $row['is_active'],
            'has_1_month' => (bool) $row['has_1_month'],
            'has_12_month' => (bool) $row['has_12_month'],
            'edit' => [
                'name' => $row['name'],
                'price' => $row['price'],
                'max_patients' => $row['max_patients'],
                'max_storage_gb' => $row['max_storage_gb'],
                'desc' => $row['desc'],
                'is_active' => $row['is_active'],
                'has_1_month' => $row['has_1_month'],
                'has_12_month' => $row['has_12_month'],
                'duration_days' => $row['duration_days'],
                'features' => $row['features'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function addonCard(AddonCatalog $addon): array
    {
        $amount = (float) $addon->price;

        return [
            'id' => EncryptedId::encode((int) $addon->id),
            'name' => (string) $addon->name,
            'addon_key' => (string) $addon->addon_key,
            'is_active' => (bool) $addon->is_active,
            'price' => (string) $addon->price,
            'price_label' => '$'.($amount === floor($amount) ? number_format($amount, 0) : number_format($amount, 2)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPlan(Request $request, ?int $ignoreId = null): array
    {
        $constraints = SubscriptionPlanFormMapper::planFieldConstraints();
        $payload = SubscriptionPlanFormMapper::normalizeDurationDaysFields($request->all());
        $payload = SubscriptionPlanFormMapper::normalizeFeaturesFields($payload);
        if (! array_key_exists('features', $payload)) {
            $payload['features'] = SubscriptionPlanFormMapper::featuresToEditFormData(null);
        }

        $nameRule = ['required', 'string', 'min:'.$constraints['name_min'], 'max:'.$constraints['name_max'], 'unique:subscription_plans,name'];
        if ($ignoreId !== null) {
            $nameRule = ['required', 'string', 'min:'.$constraints['name_min'], 'max:'.$constraints['name_max'], 'unique:subscription_plans,name,'.$ignoreId];
        }

        $validated = validator($payload, [
            'name' => $nameRule,
            'price' => ['required', 'numeric', 'min:'.$constraints['price_min'], 'lt:'.$constraints['price_lt']],
            'max_patients' => ['required', 'integer', 'min:0', 'lt:'.$constraints['max_patients_lt']],
            'max_storage_gb' => ['required', 'integer', 'min:0', 'max:'.$constraints['max_storage_gb_max']],
            'desc' => ['nullable', 'string', 'max:'.$constraints['desc_max']],
            'is_active' => ['boolean'],
            'has_1_month' => ['boolean'],
            'has_12_month' => ['boolean'],
            'duration_days' => ['nullable', 'integer', 'min:'.$constraints['duration_days_min'], 'max:'.$constraints['duration_days_max']],
        ])->validate();

        $validated['features'] = $payload['features'];

        if (! SubscriptionPlanFieldGuard::payloadHasDuration($validated)) {
            throw ValidationException::withMessages(['has_12_month' => SubscriptionPlanFieldGuard::billingPeriodRequiredMessage()]);
        }

        return SubscriptionPlanFormMapper::normalizeStorageFields($validated);
    }

    private function storageLabel(int $mb): string
    {
        if ($mb >= 1024) {
            $gb = $mb / 1024;

            return ($gb === floor($gb) ? (string) (int) $gb : number_format($gb, 1)).' GB';
        }

        return $mb.' MB';
    }
}
