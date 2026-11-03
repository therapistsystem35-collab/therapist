<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\Models\Subscription as SubscriptionModel;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Subscriptions\Services\SubscriptionRenewalGate;
use App\Domains\Subscriptions\Services\TherapistSelfSubscriptionService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAccountService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionCancellationService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionHistoryService;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Repositories\QuotaLimitRepository;
use App\Domains\Therapists\Services\TherapistUsageService;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use App\Domains\Users\Models\User;
use App\Support\Localization\PublicTranslator;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Physio subscription page (Filament Subscription + SubscriptionHistoryTable).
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
    ): JsonResponse {
        $user = $this->therapist($request);
        $account = $accountService->buildAccountContext($user);
        $usage = $usageService->snapshotForTherapist((int) $user->id);
        $trends = $usageService->trendsForTherapist((int) $user->id, 30);
        $purchaseEnabled = $adminSettingService->isPlansPurchaseEnabled();
        $preview = $previewService->buildPreviewPayload(activeOnly: true, excludeZeroPrice: true);
        $plans = $purchaseEnabled ? $this->publicPlans($preview['plans']) : [];

        $flash = $request->hasSession() ? $request->session()->pull('whish_flash') : null;

        return response()->json([
            'data' => [
                'plans_purchase_enabled' => $purchaseEnabled,
                'subscribe_locked' => $renewalGate->isLocked($user),
                'subscribe_locked_message' => $renewalGate->lockedMessage($user),
                'account' => $this->publicAccount($account),
                'usage' => $usage,
                'trends' => $trends,
                'patient_capacity' => $this->patientCapacity($user, $account, $usage, $quotaLimitRepository),
                'periods' => $preview['periods'],
                'plans' => $plans,
                'maximum_yearly_saving' => $this->maximumYearlySaving($plans),
                'contact_url' => route('contact.show', [
                    'locale' => in_array(app()->getLocale(), ['en', 'ar'], true) ? app()->getLocale() : 'en',
                ]),
                'whish_flash' => is_array($flash) && filled($flash['message'] ?? null) ? [
                    'type' => (string) ($flash['type'] ?? 'info'),
                    'message' => (string) $flash['message'],
                ] : null,
            ],
        ]);
    }

    public function history(Request $request, TherapistSubscriptionHistoryService $history): JsonResponse
    {
        $user = $this->therapist($request);
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'order' => ['sometimes', 'string', 'in:newest,oldest'],
            'date' => ['sometimes', 'string', 'max:32'],
            'record_type' => ['sometimes', 'string', 'in:all,subscriptions,validity_days'],
        ]);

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

        return response()->json([
            'data' => [
                'rows' => array_map(fn (array $row): array => $this->publicHistoryRow($row), $paginator->items()),
                'total' => $paginator->total(),
                'history_total' => $history->countForTherapist((int) $user->id),
                'dates' => $history->listCreatedDatesForTherapist((int) $user->id),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ],
        ]);
    }

    public function store(Request $request, TherapistSelfSubscriptionService $action, SubscriptionRenewalGate $renewalGate, AdminSettingService $settings): JsonResponse
    {
        $user = $this->therapist($request);
        Gate::authorize('subscribe', SubscriptionModel::class);

        if (! $settings->isPlansPurchaseEnabled()) {
            return response()->json(['message' => 'Plan changes are unavailable right now.'], 422);
        }

        if ($renewalGate->isLocked($user)) {
            return response()->json(['message' => $renewalGate->lockedMessage($user)], 422);
        }

        $profile = $user->therapistProfile;
        if ($profile === null) {
            return response()->json(['message' => 'Therapist profile not found.'], 422);
        }

        $validated = Validator::validate($request->all(), [
            'plan_id' => ['required', 'string'],
            'duration_months' => ['required', 'integer', 'in:'.implode(',', SubscriptionPlanPricing::billingPeriodMonths())],
        ], [
            'plan_id.required' => 'The plan field is required.',
            'duration_months.required' => 'The billing period field is required.',
            'duration_months.in' => 'The selected billing period is invalid.',
        ]);

        try {
            $result = $action->subscribe(new SubscribeTherapistPlanData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $user->id,
                planId: EncryptedId::decode((string) $validated['plan_id']),
                durationMonths: (int) $validated['duration_months'],
            ));
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        if ($result->redirectToWhish && filled($result->collectUrl)) {
            return response()->json(['data' => ['redirect' => $result->collectUrl]]);
        }

        $subscription = $result->subscription;
        if ($subscription === null) {
            return response()->json(['message' => 'Checkout did not return a subscription.'], 422);
        }

        $subscription->loadMissing('plan');
        $profile->refresh();
        $durationMonths = (int) $subscription->duration;
        $amount = (float) $subscription->total_price;

        return response()->json([
            'data' => [
                'thank_you' => [
                    'planName' => (string) ($subscription->plan?->name ?? 'your plan'),
                    'periodLabel' => $durationMonths === 1 ? '1 month' : $durationMonths.' months',
                    'totalLabel' => '$'.($amount === floor($amount) ? number_format($amount, 0) : number_format($amount, 2)),
                    'endsAtLabel' => $profile->subscription_ends_at?->format('M j, Y') ?? '',
                ],
            ],
        ]);
    }

    public function cancel(Request $request, SubscriptionRepository $subscriptions, TherapistSubscriptionCancellationService $action): JsonResponse
    {
        $user = $this->therapist($request);
        $subscription = $subscriptions->findLatestCancellablePlanSubscriptionForTherapist((int) $user->id);

        if ($subscription === null) {
            return response()->json(['message' => 'No active plan subscription was found.'], 422);
        }

        Gate::authorize('cancel', $subscription);

        try {
            $newEndsAt = $action->cancelForTherapist(new CancelTherapistSubscriptionData((int) $user->id));
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'data' => [
                'ends_at_label' => $newEndsAt->format('M j, Y'),
                'message' => 'Your access continues until '.$newEndsAt->format('M j, Y').' so you can renew or choose another plan.',
            ],
        ]);
    }

    private function therapist(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist() && (bool) $user->is_active, 403);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $account
     * @return array<string, mixed>
     */
    private function publicAccount(array $account): array
    {
        $planId = $account['current_plan_id'] ?? null;
        $account['current_plan_id'] = is_numeric($planId) ? EncryptedId::encode((int) $planId) : null;

        return $account;
    }

    /**
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>  $usage
     * @return array{base: int|null, extra: int, effective: int|null, label: string}
     */
    private function patientCapacity(User $user, array $account, array $usage, QuotaLimitRepository $quotaLimitRepository): array
    {
        $base = isset($account['current_plan']['max_patients']) ? (int) $account['current_plan']['max_patients'] : null;
        $effective = $usage['patients']['max'] ?? null;
        $extra = $quotaLimitRepository->sumNumberForTherapist((int) $user->id, QuotaLimitType::Patients);

        return [
            'base' => $base,
            'extra' => $extra,
            'effective' => is_numeric($effective) ? (int) $effective : null,
            'label' => TherapistUsageFormatter::formatPatientLimitBreakdown(
                $base,
                TherapistUsageFormatter::isUnlimited($base),
                $extra,
                is_numeric($effective) ? (int) $effective : null,
            ),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $plans
     * @return list<array<string, mixed>>
     */
    private function publicPlans(array $plans): array
    {
        return array_map(function (array $plan): array {
            $name = (string) $plan['name'];
            $isStarter = strcasecmp($name, 'Starter') === 0;
            $isBasic = strcasecmp($name, 'Basic') === 0;
            $plan['id'] = EncryptedId::encode((int) $plan['id']);
            $plan['tier'] = $isStarter ? 'starter' : ($isBasic ? 'basic' : 'other');
            $features = [[
                'text' => PublicTranslator::trans('marketing.features.plan_limits', [
                    'patients' => (int) $plan['max_patients'],
                    'count' => (int) $plan['max_patients'],
                    'storage' => $plan['max_storage_label'],
                ]),
                'tone' => 'ok',
            ], [
                'text' => __('marketing.features.plan_feature_appointments_records'),
                'tone' => 'ok',
            ], [
                'text' => __('marketing.features.plan_feature_cases_sessions'),
                'tone' => 'ok',
            ], [
                'text' => __('marketing.features.plan_feature_progress_reports'),
                'tone' => 'ok',
            ]];

            if ($isStarter) {
                $features[] = ['text' => __('marketing.features.plan_feature_partial_analytics'), 'tone' => 'ok'];
                $features[] = ['text' => __('marketing.features.plan_feature_whatsapp_reminders'), 'tone' => 'unavailable'];
            } elseif ($isBasic) {
                $features[] = ['text' => __('marketing.features.plan_feature_full_analytics'), 'tone' => 'ok'];
                $features[] = ['text' => __('marketing.features.plan_feature_whatsapp_reminders'), 'tone' => 'highlight'];
            }

            $plan['features'] = $features;

            return $plan;
        }, $plans);
    }

    /**
     * @param  list<array<string, mixed>>  $plans
     */
    private function maximumYearlySaving(array $plans): int
    {
        $maximum = 0;

        foreach ($plans as $plan) {
            $monthly = $plan['periods']['1'] ?? null;
            $yearly = $plan['periods']['12'] ?? null;

            if (! is_array($monthly) || ! is_array($yearly) || ! ($monthly['available'] ?? false) || ! ($yearly['available'] ?? false)) {
                continue;
            }

            $monthlyPrice = (float) ($monthly['discounted_display_total'] ?? $monthly['base_display_total'] ?? 0);
            $yearlyTotal = (float) ($yearly['discounted_total'] ?? $yearly['base_total'] ?? 0);
            $yearlyMonthlyEquivalent = $yearlyTotal / 12;

            if ($monthlyPrice > 0 && $yearlyMonthlyEquivalent < $monthlyPrice) {
                $maximum = max($maximum, (int) round((($monthlyPrice - $yearlyMonthlyEquivalent) / $monthlyPrice) * 100));
            }
        }

        return $maximum;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function publicHistoryRow(array $row): array
    {
        $raw = str_replace("\u{00a0}", ' ', (string) ($row['created_at'] ?? '—'));
        $created = null;

        if ($raw !== '—') {
            try {
                $created = Carbon::createFromFormat('Y-m-d H:i', $raw);
            } catch (\Throwable) {
                $created = null;
            }
        }

        unset($row['sort_at']);
        $row['id'] = EncryptedId::encode((int) $row['id']);
        $row['date_label'] = $created?->format('M j, Y');
        $row['time_label'] = $created?->format('g:i A');
        $variant = (string) ($row['status_variant'] ?? '');
        $row['status_variant'] = in_array($variant, ['success', 'info', 'gray'], true) ? $variant : 'danger';

        return $row;
    }
}
