@php
    use App\Support\Localization\PublicTranslator;

    /** @var array<string, mixed> $plan */
    $planId = (int) $plan['id'];
    $isStarter = strcasecmp((string) $plan['name'], 'Starter') === 0;
    $isBasic = strcasecmp((string) $plan['name'], 'Basic') === 0;
    $isCurrentPlan = (int) ($currentPlanId ?? 0) === $planId;
@endphp

<article
    @class([
        'plans-view-mode__card',
        'plans-view-mode__card--current' => $isCurrentPlan,
        'plans-view-mode__card--recommended' => ! $isCurrentPlan && $isBasic,
    ])
    x-bind:class="{ 'plans-view-mode__card--unavailable': ! planPeriodById({{ $planId }})?.available }"
    aria-label="{{ $plan['name'] }} plan card"
    wire:key="physio-plan-card-{{ $planId }}"
>
    <div class="plans-view-mode__card-top">
        <h3 class="plans-view-mode__card-name">{{ $plan['name'] }}</h3>
        @if ($isCurrentPlan)
            <span class="plans-view-mode__badge plans-view-mode__badge--current">Current plan</span>
        @elseif ($isBasic)
            <span class="plans-view-mode__badge plans-view-mode__badge--recommended">Recommended</span>
        @endif
    </div>

    <div class="plans-view-mode__pricing" aria-label="Price for selected period">
        <template x-if="planPeriodById({{ $planId }})?.available">
            <div class="plans-view-mode__pricing-inner">
                <div class="plans-view-mode__price-stack">
                    <span class="plans-view-mode__price-original" x-show="planPeriodById({{ $planId }})?.has_discount" x-text="periodDisplayLabel(planPeriodById({{ $planId }}), false)"></span>
                    <span class="plans-view-mode__price-amount" x-text="periodDisplayLabel(planPeriodById({{ $planId }}), !!planPeriodById({{ $planId }})?.has_discount)"></span>
                    <span class="plans-view-mode__price-qualifier">/ month</span>
                </div>
                <p class="plans-view-mode__price-period" x-text="billingSummary(planPeriodById({{ $planId }}))"></p>
                <template x-if="planPeriodById({{ $planId }})?.has_discount">
                    <p class="plans-view-mode__discount-pill" x-text="discountPillLabel(planPeriodById({{ $planId }}))"></p>
                </template>
            </div>
        </template>
        <template x-if="! planPeriodById({{ $planId }})?.available">
            <div class="plans-view-mode__pricing-unavailable">
                <p class="plans-view-mode__pricing-unavailable-title">Not offered</p>
                <p class="plans-view-mode__pricing-unavailable-copy">This plan is not available for <span x-text="periodLabel(selectedMonths)"></span>.</p>
            </div>
        </template>
    </div>

    <template x-if="planPeriodById({{ $planId }})?.available">
        <button
            type="button"
            @class([
                'plans-view-mode__subscribe-btn',
                'plans-view-mode__subscribe-btn--current' => $isCurrentPlan,
            ])
            x-bind:disabled="subscribeLocked || {{ $isCurrentPlan ? 'true' : 'false' }}"
            x-on:click="openSubscribeModal(planById({{ $planId }}))"
        >{{ $isCurrentPlan ? 'Your current plan' : 'Switch to '.$plan['name'] }}</button>
    </template>

    <div class="plans-view-mode__card-divider" aria-hidden="true"></div>

    <ul class="plans-view-mode__features" aria-label="{{ $plan['name'] }} plan features">
        <li>
            <svg class="plans-view-mode__feature-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
            <span>{{ PublicTranslator::trans('public/features.plan_limits', ['patients' => (int) $plan['max_patients'], 'count' => (int) $plan['max_patients'], 'storage' => $plan['max_storage_label']]) }}</span>
        </li>
        <li><svg class="plans-view-mode__feature-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>{{ __('public/features.plan_feature_appointments_records') }}</span></li>
        <li><svg class="plans-view-mode__feature-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>{{ __('public/features.plan_feature_cases_sessions') }}</span></li>
        <li><svg class="plans-view-mode__feature-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>{{ __('public/features.plan_feature_progress_reports') }}</span></li>
        @if ($isStarter)
            <li><svg class="plans-view-mode__feature-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>{{ __('public/features.plan_feature_partial_analytics') }}</span></li>
            <li class="plans-view-mode__feature--unavailable"><svg class="plans-view-mode__feature-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg><span>{{ __('public/features.plan_feature_whatsapp_reminders') }}</span></li>
        @elseif ($isBasic)
            <li><svg class="plans-view-mode__feature-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>{{ __('public/features.plan_feature_full_analytics') }}</span></li>
            <li class="plans-view-mode__feature--highlight"><svg class="plans-view-mode__feature-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>{{ __('public/features.plan_feature_whatsapp_reminders') }}</span></li>
        @endif
    </ul>
</article>
