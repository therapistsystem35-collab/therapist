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
use App\Domains\Subscriptions\Requests\AdminSubscriptionPlanRules;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFieldGuard;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use App\Http\Data\Admin\SubscriptionPlans\AddonCatalogData;
use App\Http\Data\Admin\SubscriptionPlans\AdminPlanCardData;
use App\Http\Data\Admin\SubscriptionPlans\PlanFeatureCatalogData;
use App\Http\Data\Admin\SubscriptionPlans\SubscriptionPlanListMetaData;
use App\Http\Data\Admin\SubscriptionPlans\SubscriptionPlanPreviewData;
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

        return new JsonResponse([
            'data' => $rows->map(static fn (SubscriptionPlan $plan): AdminPlanCardData => AdminPlanCardData::forPlan($plan))->values()->all(),
            'meta' => new SubscriptionPlanListMetaData(
                hasAny: $plans->listAll(null)->isNotEmpty(),
                featureCatalog: PlanFeatureCatalogData::build(),
            ),
            'addons' => config('subscriptions.addons_purchasable')
                ? $addons->listAll()->map(static fn (AddonCatalog $addon): AddonCatalogData => AddonCatalogData::forAddon($addon))->values()->all()
                : [],
        ]);
    }

    public function preview(SubscriptionPlanPreviewService $preview): JsonResponse
    {
        Gate::authorize('viewAny', SubscriptionPlan::class);

        return new JsonResponse(['data' => SubscriptionPlanPreviewData::forPayload($preview->buildPreviewPayload(activeOnly: true))]);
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

        $trialError = SubscriptionPlanFieldGuard::freeTrialShapeError(
            (bool) ($validated['is_free_trial'] ?? false),
            (float) $validated['price'],
            (bool) ($validated['has_1_month'] ?? false),
            (bool) ($validated['has_12_month'] ?? false),
            SubscriptionPlanFieldGuard::payloadDurationDays($validated),
        );
        if ($trialError !== null) {
            throw ValidationException::withMessages([$trialError['field'] => $trialError['message']]);
        }

        return SubscriptionPlanFormMapper::normalizeStorageFields($validated);
    }
}
