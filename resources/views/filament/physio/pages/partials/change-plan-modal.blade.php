@php
    $maximumYearlySaving = 0;

    foreach ($plans as $plan) {
        $monthly = $plan['periods']['1'] ?? null;
        $yearly = $plan['periods']['12'] ?? null;

        if (! ($monthly['available'] ?? false) || ! ($yearly['available'] ?? false)) {
            continue;
        }

        $monthlyPrice = (float) ($monthly['discounted_display_total'] ?? $monthly['base_display_total'] ?? 0);
        $yearlyTotal = (float) ($yearly['discounted_total'] ?? $yearly['base_total'] ?? 0);
        $yearlyMonthlyEquivalent = $yearlyTotal / 12;

        if ($monthlyPrice > 0 && $yearlyMonthlyEquivalent < $monthlyPrice) {
            $maximumYearlySaving = max(
                $maximumYearlySaving,
                (int) round((($monthlyPrice - $yearlyMonthlyEquivalent) / $monthlyPrice) * 100),
            );
        }
    }
@endphp

<x-form-modal
    title="Change plan"
    subtitle="Choose a billing period, then select a plan."
    alpine-show="planModalOpen"
    wire-reset-method="resetSubscribeModal"
    alpine-close-method="closePlanModal"
    dialog-id="physio-change-plan"
    modal-class="physio-change-plan-modal"
>
    <div class="physio-change-plan">
        @if ($subscribeLocked)
            <div class="plans-view-mode__renew-lock" role="status">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect width="16" height="12" x="4" y="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                <div>
                    <p class="plans-view-mode__renew-lock-title">Renewal locked</p>
                    <p class="plans-view-mode__renew-lock-text">{{ $subscribeLockedMessage }}</p>
                    <button
                        type="button"
                        class="plans-view-mode__renew-lock-action"
                        x-on:click="closePlanModal(); openCancelModal()"
                    >Cancel subscription to change plan</button>
                </div>
            </div>
        @endif

        <div class="plans-view-mode__billing-bar">
            <div class="plans-view-mode__billing-toggle" role="group" aria-label="Billing period">
                <template x-for="months in periods" :key="months">
                    <button type="button" class="plans-view-mode__billing-toggle-btn" x-bind:class="{ 'plans-view-mode__billing-toggle-btn--active': selectedMonths === months }" x-on:click="selectedMonths = months" x-bind:aria-pressed="(selectedMonths === months).toString()">
                        <span x-text="months === 1 ? 'Monthly' : 'Yearly'"></span>
                        @if ($maximumYearlySaving > 0)
                            <span x-show="months === 12" class="plans-view-mode__billing-saving">Save {{ $maximumYearlySaving }}%</span>
                        @endif
                    </button>
                </template>
            </div>
        </div>

        @if ($plans === [])
            <x-ui.empty-state title="No plans available" description="Paid subscription plans will appear here when they are available." icon="rectangle-stack" />
        @else
            <div class="plans-view-mode__grid" aria-live="polite">
                @foreach ($plans as $plan)
                    @include('filament.physio.pages.partials.subscription-plan-card', [
                        'plan' => $plan,
                        'currentPlanId' => $accountContext['current_plan_id'] ?? null,
                    ])
                @endforeach
            </div>
        @endif

        <p class="physio-change-plan__custom-note">
            Running a clinic?
            <a href="{{ route('contact.show', ['locale' => in_array(app()->getLocale(), ['en', 'ar'], true) ? app()->getLocale() : 'en']) }}">Contact us for a custom setup.</a>
        </p>
    </div>
</x-form-modal>
