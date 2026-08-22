@php
    $storage = $this->usageStats['storage'] ?? null;
    $plansPurchaseEnabled = $plansPurchaseEnabled ?? true;
@endphp

@if ($accountContext['current_plan'] !== null)
    @php
        $currentPlan = $accountContext['current_plan'];
        $currentPlanDurationMonths = (int) ($currentPlan['duration_months'] ?? 0);
        $isActive = (bool) ($accountContext['has_active_subscription'] ?? false);
        $isCancelledGracePeriod = (bool) ($accountContext['is_cancelled_grace_period'] ?? false);
        $badgeVariant = $isCancelledGracePeriod ? 'cancelled' : ($isActive ? 'active' : 'expired');
    @endphp

    <section
        class="physio-subscription-current {{ $isActive ? '' : 'physio-subscription-current--expired' }}"
        aria-label="Your registered subscription"
    >
        <div class="physio-subscription-current__inner">
            <div class="physio-subscription-current__head">
                <div>
                    <p class="physio-subscription-current__eyebrow">Your registered plan</p>
                    <h2 class="physio-subscription-current__title">{{ $currentPlan['plan_name'] }}</h2>
                    <p class="physio-subscription-current__subtitle">
                        Last subscription recorded on {{ $currentPlan['registered_at_label'] }}
                    </p>
                    @if ($isCancelledGracePeriod)
                        <p class="physio-subscription-current__grace-note">
                            Your plan was cancelled. Access continues until
                            {{ $accountContext['subscription_ends_at_label'] ?? '—' }} so you can renew or choose another plan.
                        </p>
                    @endif
                </div>
                <span class="physio-subscription-current__badge physio-subscription-current__badge--{{ $badgeVariant }}">
                    {{ $currentPlan['status_label'] }}
                </span>
            </div>

            <div class="physio-subscription-current__grid">
                <div class="physio-subscription-current__stat">
                    <span class="physio-subscription-current__stat-label">Billing period</span>
                    <span class="physio-subscription-current__stat-value">{{ $currentPlan['duration_label'] }}</span>
                </div>
                <div class="physio-subscription-current__stat">
                    <span class="physio-subscription-current__stat-label">
                        {{ $currentPlanDurationMonths === 12 ? 'Rate' : 'Amount paid' }}
                    </span>
                    <span class="physio-subscription-current__stat-value">
                        {{ $currentPlanDurationMonths === 12 ? $currentPlan['display_price_label'].' / month' : $currentPlan['total_price_label'] }}
                    </span>
                    @if ($currentPlanDurationMonths === 12)
                        <span class="physio-subscription-current__stat-note">
                            {{ $currentPlan['supporting_price_label'] }}
                        </span>
                    @endif
                </div>
                <div class="physio-subscription-current__stat">
                    <span class="physio-subscription-current__stat-label">Access until</span>
                    <span class="physio-subscription-current__stat-value">
                        {{ $accountContext['subscription_ends_at_label'] ?? '—' }}
                    </span>
                </div>
                @if ($isActive && $accountContext['days_remaining'] !== null)
                    <div class="physio-subscription-current__stat">
                        <span class="physio-subscription-current__stat-label">Time remaining</span>
                        <span class="physio-subscription-current__stat-value">
                            @if ($accountContext['days_remaining'] === 0)
                                Ends today
                            @elseif ($accountContext['days_remaining'] === 1)
                                1 day left
                            @else
                                {{ number_format($accountContext['days_remaining']) }} days left
                            @endif
                        </span>
                    </div>
                @endif
                @if ($currentPlan['max_patients'] !== null)
                    <div class="physio-subscription-current__stat">
                        <span class="physio-subscription-current__stat-label">Patient limit</span>
                        <span class="physio-subscription-current__stat-value">
                            Up to {{ number_format((int) $currentPlan['max_patients']) }}
                        </span>
                    </div>
                @endif
            </div>

            @if (is_array($storage))
                <div class="physio-subscription-current__storage">
                    <div class="physio-subscription-current__storage-head">
                        <span class="physio-subscription-current__stat-label">Storage usage</span>
                        <span class="physio-subscription-current__storage-summary">{{ $storage['summary_label'] }}</span>
                    </div>

                    @if ($storage['is_unlimited'])
                        <p class="physio-subscription-current__storage-caption">No storage limit on your account.</p>
                    @elseif ($storage['percent'] !== null)
                        <div
                            class="physio-subscription-usage__meter physio-subscription-usage__meter--lg"
                            role="progressbar"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-valuenow="{{ $storage['percent'] }}"
                            aria-label="Storage used"
                        >
                            <div
                                class="physio-subscription-usage__meter-fill"
                                style="width: {{ $storage['percent'] }}%;"
                            ></div>
                        </div>
                        <p class="physio-subscription-current__storage-caption">
                            {{ $storage['percent'] }}% of your storage limit
                        </p>
                    @else
                        <p class="physio-subscription-current__storage-caption">{{ $storage['used_label'] }} used</p>
                    @endif
                </div>
            @endif
        </div>
    </section>
@else
    <article class="physio-subscription-usage__card physio-subscription-usage__card--plan-empty">
        <p class="physio-subscription-usage__label">Your plan</p>
        <p class="physio-subscription-usage__value">No active plan</p>
        <p class="physio-subscription-usage__caption">
            @if ($plansPurchaseEnabled)
                Choose a plan below to unlock full account access.
            @else
                Plan purchasing is temporarily unavailable — check back soon.
            @endif
        </p>

        @if (is_array($storage))
            <div class="physio-subscription-current__storage physio-subscription-current__storage--empty-plan">
                <div class="physio-subscription-current__storage-head">
                    <span class="physio-subscription-current__stat-label">Storage usage</span>
                    <span class="physio-subscription-current__storage-summary">{{ $storage['summary_label'] }}</span>
                </div>

                @if ($storage['is_unlimited'])
                    <p class="physio-subscription-current__storage-caption">No storage limit on your account.</p>
                @elseif ($storage['percent'] !== null)
                    <div
                        class="physio-subscription-usage__meter physio-subscription-usage__meter--lg"
                        role="progressbar"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="{{ $storage['percent'] }}"
                        aria-label="Storage used"
                    >
                        <div
                            class="physio-subscription-usage__meter-fill"
                            style="width: {{ $storage['percent'] }}%;"
                        ></div>
                    </div>
                    <p class="physio-subscription-current__storage-caption">
                        {{ $storage['percent'] }}% of your storage limit
                    </p>
                @else
                    <p class="physio-subscription-current__storage-caption">{{ $storage['used_label'] }} used</p>
                @endif
            </div>
        @endif
    </article>
@endif
