@if ($accountContext['current_plan'] !== null)
    @php
        $currentPlan = $accountContext['current_plan'];
        $durationMonths = (int) ($currentPlan['duration_months'] ?? 0);
        $daysRemaining = $accountContext['days_remaining'] ?? null;
        $termDays = max(1, $durationMonths * 30);
        $termUsedPercent = $daysRemaining !== null
            ? max(0, min(100, round((($termDays - min($termDays, (int) $daysRemaining)) / $termDays) * 100, 1)))
            : 100;
        $isActive = (bool) ($accountContext['has_active_subscription'] ?? false);
        $isCancelled = (bool) ($accountContext['is_cancelled_grace_period'] ?? false);
        $badgeVariant = $isCancelled ? 'cancelled' : ($isActive ? 'current' : 'expired');
        $badgeLabel = $isCancelled ? 'Cancelled' : ($isActive ? 'Current plan' : 'Expired');
    @endphp

    <section class="physio-subscription-current" aria-labelledby="physio-current-plan-heading">
        <div class="physio-subscription-current__head">
            <div class="physio-subscription-current__identity">
                <div class="physio-subscription-current__title-row">
                    <h2 id="physio-current-plan-heading" class="physio-subscription-current__title">{{ $currentPlan['plan_name'] }}</h2>
                    <span class="physio-subscription-current__badge physio-subscription-current__badge--{{ $badgeVariant }}">{{ $badgeLabel }}</span>
                </div>
                <p class="physio-subscription-current__price">{{ $currentPlan['display_price_label'] }} <span>/ month</span></p>
                @if ($durationMonths === 12)
                    <p class="physio-subscription-current__billing-note">{{ $currentPlan['supporting_price_label'] }}</p>
                @elseif ($durationMonths > 0)
                    <p class="physio-subscription-current__billing-note">billed monthly</p>
                @endif
            </div>

            @if (($accountContext['can_cancel_subscription'] ?? false) === true)
                <div class="physio-subscription-manage" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.stop="open = false">
                    <button type="button" class="physio-subscription-manage__trigger" x-on:click="open = !open" x-bind:aria-expanded="open.toString()" aria-controls="physio-subscription-manage-menu">
                        <span>Manage</span>
                        <x-heroicon-o-chevron-down aria-hidden="true" />
                    </button>
                    <div id="physio-subscription-manage-menu" class="physio-subscription-manage__menu" x-show="open" x-transition.opacity x-cloak>
                        <button type="button" class="physio-subscription-manage__danger" x-on:click="open = false; openCancelModal()">Cancel subscription</button>
                    </div>
                </div>
            @endif
        </div>

        <div class="physio-subscription-current__access">
            <div>
                <p class="physio-subscription-current__access-label">Access until</p>
                <p class="physio-subscription-current__access-date">{{ $accountContext['subscription_ends_at_label'] ?? '—' }}</p>
            </div>
            @if ($isActive && $daysRemaining !== null)
                <p class="physio-subscription-current__days">{{ (int) $daysRemaining === 0 ? 'Ends today' : number_format((int) $daysRemaining).' '.((int) $daysRemaining === 1 ? 'day' : 'days').' left' }}</p>
            @endif
        </div>

        @if ($isActive && $daysRemaining !== null)
            <div class="physio-subscription-current__term-meter" role="progressbar" aria-label="Subscription term used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $termUsedPercent }}">
                <span style="width: {{ $termUsedPercent }}%"></span>
            </div>
        @endif

        @if ($isCancelled)
            <p class="physio-subscription-current__grace-note">Your plan was cancelled. Access continues through the date above.</p>
        @endif
    </section>
@else
    <section class="physio-subscription-current physio-subscription-current--empty" aria-labelledby="physio-current-plan-heading">
        <h2 id="physio-current-plan-heading" class="physio-subscription-current__title">No active plan</h2>
        <p class="physio-subscription-current__empty-copy">
            @if ($plansPurchaseEnabled)
                Choose a plan to unlock full account access.
            @else
                Plan changes are unavailable right now. Please check back soon.
            @endif
        </p>
    </section>
@endif
