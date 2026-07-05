<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/subscription-plans.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    @php
        $planRowPayload = static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): array => (
            \App\Filament\Admin\Pages\SubscriptionPlans::planToRowPayload($plan)
        );

        $subscriptionPlanRowsById = $this->plans
            ->mapWithKeys(static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): array => [
                (string) $plan->id => $planRowPayload($plan),
            ])
            ->all();

        $formatPrice = static function (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): string {
            $amount = (float) $plan->price;
            $formatted = $amount === floor($amount)
                ? number_format($amount, 0)
                : number_format($amount, 2);

            return '$'.$formatted;
        };

        $formatStorage = static function (int $mb): string {
            if ($mb >= 1024) {
                $gb = $mb / 1024;

                return ($gb === floor($gb) ? (string) (int) $gb : number_format($gb, 1)).' GB';
            }

            return $mb.' MB';
        };

        $billingPeriodOptions = [
            ['key' => 'has_1_month', 'label' => '1 month'],
            ['key' => 'has_3_month', 'label' => '3 months'],
            ['key' => 'has_6_month', 'label' => '6 months'],
            ['key' => 'has_12_month', 'label' => '12 months'],
        ];

        $planBillingPeriodsAttr = static function (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): string {
            return collect([
                $plan->has_1_month ? '1' : null,
                $plan->has_3_month ? '3' : null,
                $plan->has_6_month ? '6' : null,
                $plan->has_12_month ? '12' : null,
            ])->filter()->implode(',');
        };
    @endphp

    <script>
        window.adminSubscriptionPlansPayload = @js($subscriptionPlanRowsById);
    </script>

    <div
        class="subscription-plans-page"
        x-data="{
            createModalOpen: false,
            editModalOpen: false,
            planCreateSubmitting: false,
            planEditSubmitting: false,
            editingPlanIdLocal: null,
            editPlanDraft: {
                plan_id: '',
                name: '',
                price: '',
                max_patients: 0,
                max_storage_mb: 0,
                desc: '',
                is_active: true,
                has_1_month: false,
                has_3_month: false,
                has_6_month: false,
                has_12_month: false,
            },
            plansById: window.adminSubscriptionPlansPayload || {},
            syncPlansById() {
                this.plansById = window.adminSubscriptionPlansPayload || {};
            },
            planRowFromCard(event) {
                var card = event?.currentTarget?.closest('[data-plan-row]');
                if (!card) {
                    return null;
                }

                try {
                    return JSON.parse(card.getAttribute('data-plan-row') || '');
                } catch (error) {
                    return null;
                }
            },
            mapRowToEditDraft(row) {
                return {
                    plan_id: Number(row.id),
                    name: String(row.name ?? ''),
                    price: String(row.price ?? ''),
                    max_patients: Number(row.max_patients ?? 0),
                    max_storage_mb: Number(row.max_storage_mb ?? 0),
                    desc: String(row.desc ?? ''),
                    is_active: !!row.is_active,
                    has_1_month: !!row.has_1_month,
                    has_3_month: !!row.has_3_month,
                    has_6_month: !!row.has_6_month,
                    has_12_month: !!row.has_12_month,
                };
            },
            resetEditPlanDraft() {
                this.editingPlanIdLocal = null;
                this.editPlanDraft = {
                    plan_id: '',
                    name: '',
                    price: '',
                    max_patients: 0,
                    max_storage_mb: 0,
                    desc: '',
                    is_active: true,
                    has_1_month: false,
                    has_3_month: false,
                    has_6_month: false,
                    has_12_month: false,
                };
            },
            openEditPlanModal(plan) {
                if (!plan || !plan.id) {
                    return;
                }

                this.editingPlanIdLocal = Number(plan.id);
                this.editPlanDraft = this.mapRowToEditDraft(plan);
                this.editModalOpen = true;
            },
            openEditPlanModalById(planId, event) {
                var key = String(planId);
                var plan = this.plansById[key] || this.plansById[planId] || this.planRowFromCard(event);

                if (!plan || !plan.id) {
                    return;
                }

                this.openEditPlanModal(plan);
            },
            closeEditPlanModal() {
                if (this.planEditSubmitting) return;
                this.editModalOpen = false;
                this.resetEditPlanDraft();
                $wire.resetEditForm();
            },
            closeEditPlanModalFromServer() {
                this.editModalOpen = false;
                this.resetEditPlanDraft();
            },
            submitEditPlan(formEl) {
                if (this.planEditSubmitting) return;
                if (!formEl || !formEl.reportValidity()) return;
                if (!this.editingPlanIdLocal) return;
                this.planEditSubmitting = true;
                $wire
                    .submitEditPlanFromClient(Number(this.editingPlanIdLocal), this.editPlanDraft)
                    .finally(() => { this.planEditSubmitting = false; });
            },
        }"
        x-init="
            syncPlansById();
            const onPlansPayloadUpdated = () => syncPlansById();
            document.addEventListener('livewire:morph.updated', onPlansPayloadUpdated);
            document.addEventListener('livewire:navigated', onPlansPayloadUpdated);
        "
        x-on:close-add-subscription-plan-modal.window="createModalOpen = false"
        x-on:close-edit-subscription-plan-modal.window="closeEditPlanModalFromServer()"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen) ? 'hidden' : ''"
    >
            <x-ui.admin-page-header
                title="Subscription Plans"
                subtitle="Configure plans, limits, and pricing tiers for subscribers."
            >
                <x-slot:actions>
                    <div class="subscription-plans-page__header-actions admin-page-actions">
                        <button
                            class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                            type="button"
                            x-on:click="createModalOpen = true"
                        >
                            <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Add plan</span>
                        </button>
                        <a
                            href="{{ \App\Filament\Admin\Pages\SubscriptionPlansViewMode::getUrl(panel: 'admin') }}"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                            wire:navigate
                        >
                            <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">View mode</span>
                        </a>
                    </div>
                </x-slot:actions>
            </x-ui.admin-page-header>

            <section class="subscription-plans-page__grid-section" aria-label="Subscription plan cards">
                @if ($this->plans->isNotEmpty())
                    <div class="subscription-plans-page__section-head subscription-plans-page__section-head--filters">
                        <div class="subscription-plans-page__filters-bar" wire:ignore>
                            <select
                                id="plan-status-filter"
                                class="subscription-plans-page__select"
                                aria-label="Filter plans by status"
                            >
                                <option value="all">All statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>

                            <select
                                id="plan-billing-filter"
                                class="subscription-plans-page__select"
                                aria-label="Filter plans by billing period"
                            >
                                <option value="all">All billing periods</option>
                                <option value="1">1 month</option>
                                <option value="3">3 months</option>
                                <option value="6">6 months</option>
                                <option value="12">12 months</option>
                            </select>
                        </div>
                    </div>
                @endif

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
                        <p style="margin:0;font-weight:600;color:#374151;">No subscription plans yet</p>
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
                        <p class="subscription-plans-page__filter-empty-sub">Adjust the filters to see matching plans.</p>
                    </div>

                    <div class="subscription-plans-page__grid" id="subscription-plans-cards-grid">
                        @foreach ($this->plans as $plan)
                            @php
                                $isActive = (bool) $plan->is_active;
                                $stateClass = $isActive ? 'active' : 'inactive';
                                $stateBadge = $isActive ? 'success' : 'neutral';
                                $stateLabel = $isActive ? 'Active' : 'Inactive';
                                $planActiveAttr = $isActive ? '1' : '0';
                                $planPeriodsAttr = $planBillingPeriodsAttr($plan);
                            @endphp

                            <article
                                class="subscription-plans-page__plan subscription-plans-page__plan--{{ $stateClass }}"
                                aria-label="{{ $plan->name }} plan card"
                                data-subscription-plan-active="{{ $planActiveAttr }}"
                                data-subscription-plan-periods="{{ $planPeriodsAttr }}"
                                data-plan-row="{{ e(json_encode($planRowPayload($plan), JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) }}"
                            >
                                <div class="subscription-plans-page__plan-top">
                                    <div>
                                        <h3 class="subscription-plans-page__plan-name">{{ $plan->name }}</h3>
                                        <div class="subscription-plans-page__plan-subtle">
                                            {{ $plan->desc !== null && $plan->desc !== '' ? $plan->desc : 'Subscription tier' }}
                                        </div>
                                    </div>

                                    <span class="admin-dashboard__badge admin-dashboard__badge--{{ $stateBadge }}">
                                        {{ $stateLabel }}
                                    </span>
                                </div>

                                <div class="subscription-plans-page__pricing" aria-label="Price">
                                    <span class="subscription-plans-page__price-amount">{{ $formatPrice($plan) }}</span>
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

                                <div class="subscription-plans-page__billing-periods" aria-label="Billing periods">
                                    <div class="subscription-plans-page__features-head">
                                        Billing periods
                                    </div>
                                    <div class="subscription-plans-page__period-grid">
                                        @foreach ($billingPeriodOptions as $option)
                                            @php
                                                $isEnabled = (bool) $plan->{$option['key']};
                                            @endphp
                                            <span
                                                class="subscription-plans-page__period-pill {{ $isEnabled ? 'subscription-plans-page__period-pill--on' : 'subscription-plans-page__period-pill--off' }}"
                                                title="{{ $isEnabled ? 'Offered' : 'Not offered' }}"
                                            >
                                                <span class="subscription-plans-page__period-track" aria-hidden="true">
                                                    <span class="subscription-plans-page__period-knob"></span>
                                                </span>
                                                <span class="subscription-plans-page__period-label">{{ $option['label'] }}</span>
                                            </span>
                                        @endforeach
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
                                                $formatStorage((int) $plan->max_storage_mb).' total storage',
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
                                    <a
                                        href="{{ \App\Filament\Admin\Pages\PlanDetails::getUrl(['plan_id' => (int) $plan->id], panel: 'admin') }}"
                                        class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"
                                        wire:navigate
                                    >
                                        <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                        <span class="pcd-btn__label">View</span>
                                    </a>
                                    <button
                                        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact"
                                        type="button"
                                        x-on:click="openEditPlanModalById({{ (int) $plan->id }}, $event)"
                                    >
                                        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                        <span class="pcd-btn__label">Edit</span>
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
                        <div class="subscription-plans-page__section-copy">
                            <h2 class="subscription-plans-page__section-title">Comparison</h2>
                            <p class="subscription-plans-page__section-subtitle">
                                A quick admin view of tier limits and capabilities.
                            </p>
                        </div>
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
                                            $planPeriodsAttr = $planBillingPeriodsAttr($plan);
                                        @endphp
                                        <th
                                            data-subscription-plan-active="{{ $planActiveAttr }}"
                                            data-subscription-plan-periods="{{ $planPeriodsAttr }}"
                                        >
                                            <div class="subscription-plans-page__table-tier">
                                                <span class="subscription-plans-page__table-tier-name">{{ $plan->name }}</span>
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
                                        @php
                                            $planActiveAttr = (bool) $plan->is_active ? '1' : '0';
                                            $planPeriodsAttr = $planBillingPeriodsAttr($plan);
                                        @endphp
                                        <td
                                            data-subscription-plan-active="{{ $planActiveAttr }}"
                                            data-subscription-plan-periods="{{ $planPeriodsAttr }}"
                                        >{{ $formatPrice($plan) }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td>Storage limit</td>
                                    @foreach ($this->plans as $plan)
                                        @php
                                            $planActiveAttr = (bool) $plan->is_active ? '1' : '0';
                                            $planPeriodsAttr = $planBillingPeriodsAttr($plan);
                                        @endphp
                                        <td
                                            data-subscription-plan-active="{{ $planActiveAttr }}"
                                            data-subscription-plan-periods="{{ $planPeriodsAttr }}"
                                        >{{ $formatStorage((int) $plan->max_storage_mb) }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td>Max patients</td>
                                    @foreach ($this->plans as $plan)
                                        @php
                                            $planActiveAttr = (bool) $plan->is_active ? '1' : '0';
                                            $planPeriodsAttr = $planBillingPeriodsAttr($plan);
                                        @endphp
                                        <td
                                            data-subscription-plan-active="{{ $planActiveAttr }}"
                                            data-subscription-plan-periods="{{ $planPeriodsAttr }}"
                                        >Up to {{ number_format((int) $plan->max_patients) }}</td>
                                    @endforeach
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

    @include('filament.admin.pages.partials.add-subscription-plan-modal')
    <div wire:ignore>
        @include('filament.admin.pages.partials.edit-subscription-plan-modal')
    </div>
    </div>

    <script src="{{ asset('js/filament/SubscriptionPlans/PlanStatusFilterJS.js') }}"></script>
</x-filament::page>
