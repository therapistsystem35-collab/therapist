<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\Models\Subscription as SubscriptionModel;
use App\Domains\Subscriptions\Presenters\TherapistPlanChoicesPresenter;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Requests\PhysioSubscriptionRules;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Subscriptions\Services\SubscriptionRenewalGate;
use App\Domains\Subscriptions\Services\TherapistSelfSubscriptionService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAccountService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionCancellationService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionHistoryService;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Repositories\QuotaLimitRepository;
use App\Domains\Therapists\Services\TherapistUsageService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\Subscription\PhysioSubscriptionResource;
use App\Http\Resources\Physio\Subscription\SubscriptionCheckoutResource;
use App\Http\Resources\Physio\Subscription\SubscriptionHistoryResource;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio subscription page. Checkout answers `{data: {redirect}}` when Whish takes over, else the
 * thank-you sheet; a refused checkout or cancel is a 422 on `subscription`.
 */
final class PhysioSubscriptionController
{
    public function show(
        Request $request,
        SubscriptionPlanPreviewService $previewService,
        TherapistSubscriptionAccountService $accountService,
        TherapistUsageService $usageService,
        AdminSettingService $adminSettingService,
        SubscriptionRenewalGate $renewalGate,
        QuotaLimitRepository $quotaLimitRepository,
        TherapistPlanChoicesPresenter $choices,
    ): JsonResponse {
        $user = PhysioRecords::therapist(requireActive: true);
        $account = $accountService->buildAccountContext($user);
        $usage = $usageService->snapshotForTherapist((int) $user->id);
        $trends = $usageService->trendsForTherapist((int) $user->id, 30);
        $purchaseEnabled = $adminSettingService->isPlansPurchaseEnabled();
        $preview = $previewService->buildPreviewPayload(activeOnly: true, excludeZeroPrice: true);
        $plans = $purchaseEnabled ? $choices->plans($preview['plans']) : [];

        $flash = $request->hasSession() ? $request->session()->pull('whish_flash') : null;

        return (new PhysioSubscriptionResource(
            purchaseEnabled: $purchaseEnabled,
            subscribeLocked: $renewalGate->isLocked($user),
            subscribeLockedMessage: $renewalGate->lockedMessage($user),
            account: $account,
            usage: $usage,
            trends: $trends,
            extraPatients: $quotaLimitRepository->sumNumberForTherapist((int) $user->id, QuotaLimitType::Patients),
            periods: $preview['periods'],
            plans: $plans,
            maximumYearlySaving: $choices->maximumYearlySaving($plans),
            contactUrl: route('contact.show', [
                'locale' => in_array(app()->getLocale(), ['en', 'ar'], true) ? app()->getLocale() : 'en',
            ]),
            whishFlash: is_array($flash) && filled($flash['message'] ?? null) ? [
                'type' => (string) ($flash['type'] ?? 'info'),
                'message' => (string) $flash['message'],
            ] : null,
        ))->response();
    }

    public function history(Request $request, TherapistSubscriptionHistoryService $history): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $validated = $request->validate(PhysioSubscriptionRules::historyRules());

        $filters = [
            'order' => (string) ($validated['order'] ?? 'newest'),
            'date' => (string) ($validated['date'] ?? 'all'),
            'record_type' => (string) ($validated['record_type'] ?? TherapistSubscriptionHistoryService::RECORD_TYPE_ALL),
        ];
        $page = (int) ($validated['page'] ?? 1);
        $paginator = $history->paginateForTherapist((int) $user->id, $filters, 10, $page);

        if ($paginator->isEmpty() && $paginator->total() > 0 && $page > 1) {
            $page = 1;
            $paginator = $history->paginateForTherapist((int) $user->id, $filters, 10, $page);
        }

        return (new SubscriptionHistoryResource(
            $paginator,
            $history->countForTherapist((int) $user->id),
            $history->listCreatedDatesForTherapist((int) $user->id),
        ))->response();
    }

    public function store(Request $request, TherapistSelfSubscriptionService $action, SubscriptionRenewalGate $renewalGate, AdminSettingService $settings): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        Gate::authorize('subscribe', SubscriptionModel::class);

        if (! $settings->isPlansPurchaseEnabled()) {
            throw ValidationException::withMessages(['subscription' => 'Plan changes are unavailable right now.']);
        }
        if ($renewalGate->isLocked($user)) {
            throw ValidationException::withMessages(['subscription' => $renewalGate->lockedMessage($user)]);
        }

        $profile = $user->therapistProfile;
        if ($profile === null) {
            throw ValidationException::withMessages(['subscription' => 'Therapist profile not found.']);
        }

        $validated = $request->validate(PhysioSubscriptionRules::subscribeRules(), PhysioSubscriptionRules::subscribeMessages());

        try {
            $result = $action->subscribe(new SubscribeTherapistPlanData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $user->id,
                planId: EncryptedId::decode((string) $validated['plan_id']),
                durationMonths: (int) $validated['duration_months'],
            ));
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['subscription' => $exception->getMessage()]);
        }

        if ($result->redirectToWhish && filled($result->collectUrl)) {
            return MutationResultResource::of(['redirect' => (string) $result->collectUrl]);
        }

        $subscription = $result->subscription;
        if ($subscription === null) {
            throw ValidationException::withMessages(['subscription' => 'Checkout did not return a subscription.']);
        }

        $subscription->loadMissing('plan');
        $profile->refresh();

        return (new SubscriptionCheckoutResource($subscription, $profile))->response()->setStatusCode(200);
    }

    public function cancel(Request $request, SubscriptionRepository $subscriptions, TherapistSubscriptionCancellationService $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $subscription = $subscriptions->findLatestCancellablePlanSubscriptionForTherapist((int) $user->id);
        if ($subscription === null) {
            throw ValidationException::withMessages(['subscription' => 'No active plan subscription was found.']);
        }

        Gate::authorize('cancel', $subscription);

        try {
            $newEndsAt = $action->cancelForTherapist(new CancelTherapistSubscriptionData((int) $user->id));
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['subscription' => $exception->getMessage()]);
        }

        return MutationResultResource::of(['ends_at_label' => $newEndsAt->format('M j, Y')]);
    }
}
