<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\Models\Subscription as SubscriptionModel;
use App\Domains\Subscriptions\Presenters\TherapistPlanChoicesPresenter;
use App\Domains\Subscriptions\Presenters\WhishReturnMessage;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Requests\PhysioSubscriptionRules;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Subscriptions\Services\SubscriptionRenewalGate;
use App\Domains\Subscriptions\Services\TherapistSelfSubscriptionService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAccountService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionCancellationService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionHistoryService;
use App\Domains\Subscriptions\Whish\Exceptions\PaymentInProgressException;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Repositories\QuotaLimitRepository;
use App\Domains\Therapists\Services\TherapistUsageService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Subscription\PaymentInProgressData;
use App\Http\Data\Physio\Subscription\PhysioSubscriptionData;
use App\Http\Data\Physio\Subscription\SubscriptionCheckoutData;
use App\Http\Data\Physio\Subscription\SubscriptionHistoryData;
use App\Http\Data\Physio\Subscription\SubscriptionThankYouData;
use App\Http\Resources\MutationResultResource;
use App\Support\Localization\PublicLocale;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Physio subscription page. Checkout answers `{data: {redirect}}` when Whish takes over, else the
 * thank-you sheet; a refused checkout or cancel is a 422 on `subscription`. While another payment is
 * open that 422 also carries `data.payment_in_progress.collect_url`.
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
        TherapistSelfSubscriptionService $selfService,
        WhishReturnMessage $returnMessage,
    ): JsonResponse {
        $user = PhysioRecords::therapist(requireActive: true);
        $account = $accountService->buildAccountContext($user);
        $usage = $usageService->snapshotForTherapist((int) $user->id);
        $trends = $usageService->trendsForTherapist((int) $user->id, 30);
        $purchaseEnabled = $adminSettingService->isPlansPurchaseEnabled();
        $preview = $previewService->buildPreviewPayload(activeOnly: true, excludeZeroPrice: true);
        $plans = $purchaseEnabled ? $choices->plans($preview['plans'], $account['current_plan_id'], $user->therapistProfile?->subscription_ends_at) : [];

        $flash = $request->hasSession()
            ? $request->session()->pull(WhishReturnMessage::SESSION_KEY) ?? $request->session()->pull('whish_flash')
            : null;

        return new JsonResponse(['data' => PhysioSubscriptionData::forPage(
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
                'locale' => PublicLocale::normalize(app()->getLocale()),
            ]),
            whishFlash: $returnMessage->present($flash, (int) $user->id),
            checkoutMode: $selfService->checkoutMode(),
        )]);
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

        return new JsonResponse(['data' => SubscriptionHistoryData::forPage(
            $paginator,
            $history->countForTherapist((int) $user->id),
            $history->listCreatedDatesForTherapist((int) $user->id),
        )]);
    }

    public function store(Request $request, TherapistSelfSubscriptionService $action, SubscriptionRenewalGate $renewalGate, AdminSettingService $settings): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        // Before the policy, which would answer a locked therapist with a bare 403.
        if ($renewalGate->isLocked($user)) {
            throw ValidationException::withMessages(['subscription' => $renewalGate->lockedMessage($user)]);
        }
        Gate::authorize('subscribe', SubscriptionModel::class);

        if (! $settings->isPlansPurchaseEnabled()) {
            throw ValidationException::withMessages(['subscription' => 'Plan changes are unavailable right now.']);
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
        } catch (PaymentInProgressException $exception) {
            return new JsonResponse([
                'data' => ['payment_in_progress' => new PaymentInProgressData($exception->collectUrl)],
                'message' => $exception->getMessage(),
                'errors' => ['subscription' => [$exception->getMessage()]],
            ], 422);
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

        return new JsonResponse(['data' => new SubscriptionCheckoutData(SubscriptionThankYouData::forSubscription($subscription, $profile))]);
    }

    public function cancel(Request $request, SubscriptionRepository $subscriptions, TherapistSubscriptionCancellationService $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $subscription = $subscriptions->findLatestCancellablePlanSubscriptionForTherapist((int) $user->id);
        if ($subscription === null) {
            throw ValidationException::withMessages(['subscription' => __('subscription.no_active_subscription')]);
        }

        Gate::authorize('cancel', $subscription);

        try {
            $endsAt = $action->cancelForTherapist(new CancelTherapistSubscriptionData((int) $user->id));
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['subscription' => $exception->getMessage()]);
        }

        return MutationResultResource::of(['ends_at_label' => (string) $endsAt?->format('M j, Y')]);
    }
}
