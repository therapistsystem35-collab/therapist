<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Addons\Actions\UpdateAddonCatalogAction;
use App\Domains\Subscriptions\Addons\DTO\UpdateAddonCatalogData;
use App\Domains\Subscriptions\Addons\Repositories\AddonCatalogRepository;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\ListSubscriptionPlansData;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Requests\AdminSubscriptionPlanRules;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFieldGuard;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use App\Http\Resources\Admin\SubscriptionPlans\AddonCatalogResource;
use App\Http\Resources\Admin\SubscriptionPlans\PlanFeatureCatalogPayload;
use App\Http\Resources\Admin\SubscriptionPlans\SubscriptionPlanCardResource;
use App\Http\Resources\Admin\SubscriptionPlans\SubscriptionPlanPreviewResource;
use App\Http\Resources\MutationResultResource;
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
        $validated = $request->validate(AdminSubscriptionPlanRules::listFilters());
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

        return SubscriptionPlanCardResource::collection($rows->values())
            ->additional([
                'meta' => [
                    'has_any' => $plans->listAll(null)->isNotEmpty(),
                    'feature_catalog' => PlanFeatureCatalogPayload::build(),
                ],
                'addons' => config('subscriptions.addons_purchasable')
                    ? AddonCatalogResource::collection($addons->listAll())->resolve($request)
                    : [],
            ])
            ->response();
    }

    public function preview(SubscriptionPlanPreviewService $preview): JsonResponse
    {
        Gate::authorize('viewAny', SubscriptionPlan::class);

        return (new SubscriptionPlanPreviewResource($preview->buildPreviewPayload(activeOnly: true)))->response();
    }

    public function store(Request $request, SubscriptionPlanService $plans): JsonResponse
    {
        Gate::authorize('create', SubscriptionPlan::class);
        $payload = $this->validatedPlan($request);
        $created = $plans->createPlan(CreateSubscriptionPlanDTO::fromArray($payload));

        return MutationResultResource::created((int) $created->id);
    }

    public function update(Request $request, string $plan, SubscriptionPlanRepository $plans, SubscriptionPlanService $service): JsonResponse
    {
        $record = $plans->find(EncryptedId::decode($plan));
        abort_if($record === null, 404);
        Gate::authorize('update', $record);
        $payload = $this->validatedPlan($request, (int) $record->id);
        $service->updatePlan((int) $record->id, UpdateSubscriptionPlanDTO::fromArray($payload));

        return MutationResultResource::updated();
    }

    public function updateAddon(Request $request, string $addon, AddonCatalogRepository $addons, UpdateAddonCatalogAction $action): JsonResponse
    {
        $record = $addons->findById(EncryptedId::decode($addon));
        Gate::authorize('update', $record);
        $validated = $request->validate(AdminSubscriptionPlanRules::addon());

        $action->execute(new UpdateAddonCatalogData(
            catalogId: (int) $record->id,
            price: (float) $validated['price'],
            isActive: (bool) ($validated['is_active'] ?? true),
        ));

        return MutationResultResource::updated();
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPlan(Request $request, ?int $ignoreId = null): array
    {
        $payload = SubscriptionPlanFormMapper::normalizeDurationDaysFields($request->all());
        $payload = SubscriptionPlanFormMapper::normalizeFeaturesFields($payload);
        if (! array_key_exists('features', $payload)) {
            $payload['features'] = SubscriptionPlanFormMapper::featuresToEditFormData(null);
        }

        $validated = validator($payload, AdminSubscriptionPlanRules::plan($ignoreId), AdminSubscriptionPlanRules::planMessages(), AdminSubscriptionPlanRules::planAttributes())->validate();

        $validated['features'] = $payload['features'];

        if (! SubscriptionPlanFieldGuard::payloadHasDuration($validated)) {
            throw ValidationException::withMessages(['has_12_month' => SubscriptionPlanFieldGuard::billingPeriodRequiredMessage()]);
        }

        return SubscriptionPlanFormMapper::normalizeStorageFields($validated);
    }
}
