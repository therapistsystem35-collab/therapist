<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/subscription-plans.css') }}" rel="stylesheet">

    @php
        /**
         * Helpers — local to this view.
         * Keep purely-presentational formatting close to the markup it serves.
         */
        $formatPrice = static function (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): string {
            $amount = (float) $plan->price;
            $currency = $plan->currency ?? 'USD';

            $formatted = $amount === floor($amount)
                ? number_format($amount, 0)
                : number_format($amount, 2);

            return ($currency === 'USD' ? '$' : '').$formatted.($currency !== 'USD' ? ' '.$currency : '');
        };

        $formatStorage = static function (int $mb): string {
            if ($mb >= 1024) {
                $gb = $mb / 1024;
                return ($gb === floor($gb) ? (string) (int) $gb : number_format($gb, 1)).' GB';
            }
            return $mb.' MB';
        };

        $billingCycleLabel = static function (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): string {
            $cycle = $plan->billing_cycle;
            if ($cycle instanceof \App\Domains\Subscriptions\Enums\BillingCycle) {
                return $cycle->label();
            }
            return ucfirst((string) $cycle);
        };

        $billingCyclePeriod = static function (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): string {
            $cycle = $plan->billing_cycle;
            $value = $cycle instanceof \App\Domains\Subscriptions\Enums\BillingCycle
                ? $cycle->value
                : (string) $cycle;
            return match ($value) {
                'monthly' => '/ month',
                'quarterly' => '/ quarter',
                'yearly' => '/ year',
                default => '',
            };
        };
    @endphp

    <div class="admin-page-shell">
        <div class="admin-page-shell__card subscription-plans-page">
            <header class="subscription-plans-page__header">
                <div>
                    <h1 class="subscription-plans-page__title">Subscription Plans</h1>
                    <p class="subscription-plans-page__subtitle">
                        Configure plan offerings, limits, and availability for therapist subscribers.
                    </p>
                </div>
            </header>

            <section class="subscription-plans-page__toolbar" aria-label="Plans toolbar">
                <div class="subscription-plans-page__toolbar-left">
                    <button class="subscription-plans-page__primary-btn" type="button" data-ap-open>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M12 5v14"></path>
                            <path d="M5 12h14"></path>
                        </svg>
                        Add plan
                    </button>
                </div>

                <div class="subscription-plans-page__toolbar-right" wire:ignore>
                    <label class="subscription-plans-page__label" for="plan-status-filter">
                        Plan status
                    </label>
                    <select
                        id="plan-status-filter"
                        class="subscription-plans-page__select"
                        aria-label="Filter plans by status (local only)"
                    >
                        <option value="all">All statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </section>

            <section class="subscription-plans-page__grid-section" aria-label="Subscription plan cards">
                <div class="subscription-plans-page__section-head">
                    <h2 class="subscription-plans-page__section-title">Plan offerings</h2>
                    <p class="subscription-plans-page__section-subtitle">
                        Active plans appear as selectable options for new subscribers.
                    </p>
                </div>

                @if ($this->plans->isEmpty())
                    <div
                        style="
                            border:1px dashed #d1d5db;
                            border-radius:1rem;
                            padding:2.25rem 1.25rem;
                            text-align:center;
                            color:#6b7280;
                            background:#fafbfc;
                        "
                        aria-label="No subscription plans"
                    >
                        <p style="margin:0;font-weight:700;color:#374151;">No subscription plans yet</p>
                        <p style="margin:0.35rem 0 0;font-size:0.9rem;">
                            Click <strong>Add plan</strong> to create the first tier.
                        </p>
                    </div>
                @else
                    <div
                        id="subscription-plans-filter-empty"
                        class="subscription-plans-page__filter-empty"
                        style="display:none;"
                        role="status"
                        aria-live="polite"
                    >
                        <p class="subscription-plans-page__filter-empty-title">No plans match this filter</p>
                        <p class="subscription-plans-page__filter-empty-sub">Choose &ldquo;All statuses&rdquo; or switch the filter to see other plans.</p>
                    </div>

                    <div class="subscription-plans-page__grid" id="subscription-plans-cards-grid">
                        @foreach ($this->plans as $plan)
                            @php
                                $isActive = (bool) $plan->is_active;
                                $stateClass = $isActive ? 'active' : 'inactive';
                                $stateBadge = $isActive ? 'success' : 'neutral';
                                $stateLabel = $isActive ? 'Active' : 'Inactive';
                                $planActiveAttr = $isActive ? '1' : '0';
                            @endphp

                            <article
                                class="subscription-plans-page__plan subscription-plans-page__plan--{{ $stateClass }}"
                                aria-label="{{ $plan->name }} plan card"
                                data-subscription-plan-active="{{ $planActiveAttr }}"
                            >
                                <div class="subscription-plans-page__plan-top">
                                    <div>
                                        <h3 class="subscription-plans-page__plan-name">{{ $plan->name }}</h3>
                                        <div class="subscription-plans-page__plan-subtle">
                                            {{ $plan->desc !== null && $plan->desc !== '' ? $plan->desc : $billingCycleLabel($plan).' billing tier' }}
                                        </div>
                                    </div>

                                    <span class="admin-dashboard__badge admin-dashboard__badge--{{ $stateBadge }}">
                                        {{ $stateLabel }}
                                    </span>
                                </div>

                                <div class="subscription-plans-page__pricing" aria-label="Price">
                                    <span class="subscription-plans-page__price-amount">{{ $formatPrice($plan) }}</span>
                                    <span class="subscription-plans-page__price-period">{{ $billingCyclePeriod($plan) }}</span>
                                </div>

                                <div class="subscription-plans-page__meta-grid" aria-label="Plan limits">
                                    <div class="subscription-plans-page__meta">
                                        <div class="subscription-plans-page__meta-label">Storage limit</div>
                                        <div class="subscription-plans-page__meta-value">{{ $formatStorage((int) $plan->max_storage_mb) }}</div>
                                    </div>
                                    <div class="subscription-plans-page__meta">
                                        <div class="subscription-plans-page__meta-label">Max patients</div>
                                        <div class="subscription-plans-page__meta-value">Up to {{ number_format((int) $plan->max_patients) }}</div>
                                    </div>
                                </div>

                                <div class="subscription-plans-page__features" aria-label="Included limits">
                                    <div class="subscription-plans-page__features-head">
                                        Included limits
                                    </div>
                                    <ul class="subscription-plans-page__feature-list">
                                        @php
                                            $featureLines = [
                                                'Up to '.number_format((int) $plan->max_patients).' patients',
                                                'Up to '.number_format((int) $plan->max_documents).' documents',
                                                'Up to '.number_format((int) $plan->max_templates).' templates',
                                                $formatStorage((int) $plan->max_storage_mb).' total storage',
                                                number_format((int) $plan->max_workout_sessions_per_month).' workout sessions / month',
                                            ];
                                        @endphp
                                        @foreach ($featureLines as $feature)
                                            <li class="subscription-plans-page__feature">
                                                <span class="subscription-plans-page__check" aria-hidden="true">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M20 6L9 17l-5-5"></path>
                                                    </svg>
                                                </span>
                                                <span class="subscription-plans-page__feature-text">{{ $feature }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>

                                <div class="subscription-plans-page__plan-actions" aria-label="Plan actions">
                                    <button
                                        class="subscription-plans-page__edit-btn subscription-plans-page__edit-btn--{{ $stateClass }}"
                                        type="button"
                                        wire:click="openEditPlan({{ (int) $plan->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="openEditPlan"
                                    >
                                        <span wire:loading.remove wire:target="openEditPlan({{ (int) $plan->id }})">Edit</span>
                                        <span wire:loading wire:target="openEditPlan({{ (int) $plan->id }})">Loading…</span>
                                    </button>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>

            @if ($this->plans->isNotEmpty())
                <section
                    id="subscription-plans-comparison-section"
                    class="subscription-plans-page__comparison"
                    aria-label="Plan comparison"
                >
                    <div class="subscription-plans-page__section-head subscription-plans-page__section-head--tight">
                        <h2 class="subscription-plans-page__section-title">Comparison</h2>
                        <p class="subscription-plans-page__section-subtitle">
                            A quick admin view of tier limits and capabilities.
                        </p>
                    </div>

                    <div class="subscription-plans-page__table-wrap">
                        <table class="subscription-plans-page__table">
                            <thead>
                                <tr>
                                    <th>Feature</th>
                                    @foreach ($this->plans as $plan)
                                        @php
                                            $isActive = (bool) $plan->is_active;
                                            $badge = $isActive ? 'success' : 'neutral';
                                            $label = $isActive ? 'Active' : 'Inactive';
                                            $planActiveAttr = $isActive ? '1' : '0';
                                        @endphp
                                        <th data-subscription-plan-active="{{ $planActiveAttr }}">
                                            <div class="subscription-plans-page__table-tier">
                                                {{ $plan->name }}
                                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $badge }}">{{ $label }}</span>
                                            </div>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>

                            <tbody>
                                <tr>
                                    <td>Price</td>
                                    @foreach ($this->plans as $plan)
                                        @php $planActiveAttr = (bool) $plan->is_active ? '1' : '0'; @endphp
                                        <td data-subscription-plan-active="{{ $planActiveAttr }}">{{ $formatPrice($plan) }} {{ $billingCyclePeriod($plan) }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td>Billing cycle</td>
                                    @foreach ($this->plans as $plan)
                                        @php $planActiveAttr = (bool) $plan->is_active ? '1' : '0'; @endphp
                                        <td data-subscription-plan-active="{{ $planActiveAttr }}">{{ $billingCycleLabel($plan) }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td>Storage limit</td>
                                    @foreach ($this->plans as $plan)
                                        @php $planActiveAttr = (bool) $plan->is_active ? '1' : '0'; @endphp
                                        <td data-subscription-plan-active="{{ $planActiveAttr }}">{{ $formatStorage((int) $plan->max_storage_mb) }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td>Max patients</td>
                                    @foreach ($this->plans as $plan)
                                        @php $planActiveAttr = (bool) $plan->is_active ? '1' : '0'; @endphp
                                        <td data-subscription-plan-active="{{ $planActiveAttr }}">Up to {{ number_format((int) $plan->max_patients) }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td>Max documents</td>
                                    @foreach ($this->plans as $plan)
                                        @php $planActiveAttr = (bool) $plan->is_active ? '1' : '0'; @endphp
                                        <td data-subscription-plan-active="{{ $planActiveAttr }}">Up to {{ number_format((int) $plan->max_documents) }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td>Max templates</td>
                                    @foreach ($this->plans as $plan)
                                        @php $planActiveAttr = (bool) $plan->is_active ? '1' : '0'; @endphp
                                        <td data-subscription-plan-active="{{ $planActiveAttr }}">Up to {{ number_format((int) $plan->max_templates) }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td>Workout sessions / month</td>
                                    @foreach ($this->plans as $plan)
                                        @php $planActiveAttr = (bool) $plan->is_active ? '1' : '0'; @endphp
                                        <td data-subscription-plan-active="{{ $planActiveAttr }}">{{ number_format((int) $plan->max_workout_sessions_per_month) }}</td>
                                    @endforeach
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>
    </div>

    @include('filament.admin.SubscriptionPlansPage.AddPlan')
    @include('filament.admin.SubscriptionPlansPage.EditPlan')

    <script src="{{ asset('js/filament/SubscriptionPlans/AddPlanJS.js') }}"></script>
    <script src="{{ asset('js/filament/SubscriptionPlans/EditPlanJS.js') }}"></script>
    <script src="{{ asset('js/filament/SubscriptionPlans/PlanStatusFilterJS.js') }}"></script>
</x-filament::page>
