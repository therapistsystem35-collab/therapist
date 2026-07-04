@if ($accountContext['current_plan'] !== null)
    @php
        $currentPlan = $accountContext['current_plan'];
        $isActive = (bool) ($accountContext['has_active_subscription'] ?? false);
        $isCancelledGracePeriod = (bool) ($accountContext['is_cancelled_grace_period'] ?? false);
        $badgeVariant = $isCancelledGracePeriod ? 'cancelled' : ($isActive ? 'active' : 'expired');
    @endphp

    <section
        class="physio-subscription-current {{ $isActive ? '' : 'physio-subscription-current--expired' }}"
        aria-label="Your registered subscription"
    >
        <div class="physio-subscription-current__glow" aria-hidden="true"></div>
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
                    <span class="physio-subscription-current__stat-label">Amount paid</span>
                    <span class="physio-subscription-current__stat-value">{{ $currentPlan['total_price_label'] }}</span>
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
                @if ($currentPlan['max_storage_label'] !== null)
                    <div class="physio-subscription-current__stat">
                        <span class="physio-subscription-current__stat-label">Storage</span>
                        <span class="physio-subscription-current__stat-value">{{ $currentPlan['max_storage_label'] }}</span>
                    </div>
                @endif
            </div>
        </div>
    </section>
@endif
