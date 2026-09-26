@php
    /** @var array<string, mixed> $plan */
    $planId = (int) $plan['id'];
    $activeDiscount = $plan['active_discount'] ?? null;
    $planDesc = trim((string) ($plan['desc'] ?? ''));
    $hasPlanDesc = $planDesc !== '';
    $subscribeLocked = (bool) ($subscribeLocked ?? false);
    $subscribeLockedMessage = (string) ($subscribeLockedMessage ?? '');
@endphp

<article
    class="plans-view-mode__card"
    x-bind:class="{
        'plans-view-mode__card--unavailable': ! planPeriodById({{ $planId }})?.available,
    }"
    aria-label="{{ $plan['name'] }} plan card"
    wire:key="physio-plan-card-{{ $planId }}"
>
    <div class="plans-view-mode__card-top">
        <div class="plans-view-mode__card-intro">
            <h3 class="plans-view-mode__card-name">{{ $plan['name'] }}</h3>
            @if ($hasPlanDesc)
                <div class="plans-view-mode__card-desc-block">
                    <p
                        id="plan-desc-{{ $planId }}"
                        class="plans-view-mode__card-desc"
                        x-show="isPlanDescOpen({{ $planId }})"
                        x-cloak
                    >
                        {{ $planDesc }}
                    </p>
                    <button
                        type="button"
                        class="plans-view-mode__desc-toggle"
                        x-on:click="togglePlanDesc({{ $planId }})"
                        x-bind:aria-expanded="isPlanDescOpen({{ $planId }})"
                        aria-controls="plan-desc-{{ $planId }}"
                    >
                        <span x-show="! isPlanDescOpen({{ $planId }})">Show description</span>
                        <span x-show="isPlanDescOpen({{ $planId }})" x-cloak>Hide description</span>
                        <span
                            class="plans-view-mode__desc-toggle-icon-wrap"
                            x-bind:class="{ 'plans-view-mode__desc-toggle-icon-wrap--open': isPlanDescOpen({{ $planId }}) }"
                            aria-hidden="true"
                        >
                            <x-heroicon-o-chevron-down class="plans-view-mode__desc-toggle-icon" />
                        </span>
                    </button>
                </div>
            @endif
        </div>
        <div class="plans-view-mode__card-badges">
            <span class="plans-view-mode__badge plans-view-mode__badge--success">Active</span>
            @if ($activeDiscount !== null)
                <template x-if="planPeriodById({{ $planId }})?.has_discount">
                    <span class="plans-view-mode__badge plans-view-mode__badge--promo">Promo</span>
                </template>
            @endif
        </div>
    </div>

    <div class="plans-view-mode__pricing" aria-label="Price for selected period">
        <template x-if="planPeriodById({{ $planId }})?.available">
            <div class="plans-view-mode__pricing-inner">
                <template x-if="planPeriodById({{ $planId }})?.has_discount">
                    <div class="plans-view-mode__price-stack">
                        <span
                            class="plans-view-mode__price-original"
                            x-text="periodDisplayLabel(planPeriodById({{ $planId }}), false)"
                        ></span>
                        <span
                            class="plans-view-mode__price-amount"
                            x-text="periodDisplayLabel(planPeriodById({{ $planId }}), true)"
                        ></span>
                        <span class="plans-view-mode__price-qualifier">/ month</span>
                    </div>
                </template>
                <template x-if="! planPeriodById({{ $planId }})?.has_discount">
                    <div class="plans-view-mode__price-stack">
                        <span
                            class="plans-view-mode__price-amount"
                            x-text="periodDisplayLabel(planPeriodById({{ $planId }}), false)"
                        ></span>
                        <span class="plans-view-mode__price-qualifier">/ month</span>
                    </div>
                </template>
                <p
                    class="plans-view-mode__price-period"
                    x-show="periodSupportingLabel(planPeriodById({{ $planId }})) !== ''"
                    x-cloak
                >
                    <span x-text="periodSupportingLabel(planPeriodById({{ $planId }}))"></span>
                </p>
            </div>
        </template>
        <template x-if="! planPeriodById({{ $planId }})?.available">
            <div class="plans-view-mode__pricing-unavailable">
                <p class="plans-view-mode__pricing-unavailable-title">Not offered</p>
                <p class="plans-view-mode__pricing-unavailable-copy">
                    This plan is not available for
                    <span x-text="periodLabel(selectedMonths)"></span>.
                </p>
            </div>
        </template>
    </div>

    @if ($activeDiscount !== null)
        <template x-if="planPeriodById({{ $planId }})?.has_discount">
            <div class="plans-view-mode__discount-badge" aria-label="Active discount">
                <x-heroicon-o-tag class="plans-view-mode__discount-icon" />
                <div class="plans-view-mode__discount-copy">
                    <span class="plans-view-mode__discount-label">{{ $activeDiscount['label'] }}</span>
                    <span class="plans-view-mode__discount-expiry">{{ $activeDiscount['expiry_label'] }}</span>
                </div>
            </div>
        </template>
    @endif

    <div class="plans-view-mode__meta" aria-label="Plan limits">
        <div class="plans-view-mode__meta-item">
            <span class="plans-view-mode__meta-label">Max patients</span>
            <span class="plans-view-mode__meta-value">Up to {{ number_format((int) $plan['max_patients']) }}</span>
        </div>
        <div class="plans-view-mode__meta-item">
            <span class="plans-view-mode__meta-label">Storage</span>
            <span class="plans-view-mode__meta-value">{{ $plan['max_storage_label'] }}</span>
        </div>
    </div>

    <ul class="plans-view-mode__features" aria-label="Included features">
        <li class="plans-view-mode__feature">
            <span class="plans-view-mode__check" aria-hidden="true">
                <x-heroicon-o-check class="plans-view-mode__check-icon" />
            </span>
            <span>Up to {{ number_format((int) $plan['max_patients']) }} patients</span>
        </li>
        <li class="plans-view-mode__feature">
            <span class="plans-view-mode__check" aria-hidden="true">
                <x-heroicon-o-check class="plans-view-mode__check-icon" />
            </span>
            <span>{{ $plan['max_storage_label'] }} total storage</span>
        </li>
    </ul>

    <template x-if="planPeriodById({{ $planId }})?.available">
        <div class="plans-view-mode__subscribe-wrap">
            <button
                type="button"
                class="plans-view-mode__subscribe-btn"
                @class(['plans-view-mode__subscribe-btn--locked' => $subscribeLocked])
                @disabled($subscribeLocked)
                @if ($subscribeLocked)
                    title="{{ $subscribeLockedMessage }}"
                @endif
                x-on:click="openSubscribeModal(planById({{ $planId }}))"
            >
                {{ $subscribeLocked ? 'Renewal locked' : 'Subscribe' }}
            </button>
            @if ($subscribeLocked)
                <p class="plans-view-mode__subscribe-hint">{{ $subscribeLockedMessage }}</p>
            @endif
        </div>
    </template>
</article>
