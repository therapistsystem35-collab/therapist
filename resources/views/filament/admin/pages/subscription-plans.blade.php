<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/subscription-plans.css') }}" rel="stylesheet">
    @endpush

    @php
        $planRowPayload = static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): array => (
            \App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper::planToRowPayload($plan)
        );

        $subscriptionPlanRowsById = $this->plans
            ->mapWithKeys(static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): array => [
                (string) $plan->id => $planRowPayload($plan),
            ])
            ->all();

        $defaultPlanFeatures = \App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog::defaultFeatures();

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
            ['key' => 'has_12_month', 'label' => '12 months'],
        ];

        $hasAnyPlans = $this->hasAnyPlans;
        $hasFilteredPlans = $this->plans->isNotEmpty();
    @endphp

    <script
        type="application/json"
        id="subscription-plans-rows-payload"
        wire:key="subscription-plans-rows-{{ $this->plans->pluck('id')->join('-') }}-{{ $this->plans->count() }}"
    >@json($subscriptionPlanRowsById)</script>

    @script
    <script>
        window.subscriptionPlansPage = function subscriptionPlansPage(defaultPlanFeatures, initialPlansById, metricLabels, metricDependencyPairs, wire) {
            return {
                createModalOpen: false,
                editModalOpen: false,
                addonEditModalOpen: false,
                planCreateSubmitting: false,
                planEditSubmitting: false,
                addonEditSubmitting: false,
                editingPlanIdLocal: null,
                editingAddonIdLocal: null,
                editAddonDraft: {
                    catalog_id: '',
                    name: '',
                    addon_key: '',
                    price: '',
                    is_active: true,
                },
                editPlanDraft: {
                    plan_id: '',
                    name: '',
                    price: '',
                    max_patients: 0,
                    max_storage_gb: 0,
                    desc: '',
                    is_active: true,
                    has_1_month: false,
                    has_12_month: false,
                    duration_days: '',
                    features: defaultPlanFeatures,
                },
                plansById: initialPlansById,
                syncPlansById() {
                    var el = document.getElementById('subscription-plans-rows-payload');
                    if (!el || !el.textContent) {
                        return;
                    }
                    try {
                        this.plansById = JSON.parse(el.textContent);
                    } catch (error) {
                        // keep existing map
                    }
                },
                mapRowToEditDraft(row) {
                    return {
                        plan_id: Number(row.id),
                        name: String(row.name ?? ''),
                        price: String(row.price ?? ''),
                        max_patients: Number(row.max_patients ?? 0),
                        max_storage_gb: Number(row.max_storage_gb ?? 0),
                        desc: String(row.desc ?? ''),
                        is_active: !!row.is_active,
                        has_1_month: !!row.has_1_month,
                        has_12_month: !!row.has_12_month,
                        duration_days: row.duration_days != null && row.duration_days !== '' ? Number(row.duration_days) : '',
                        features: this.normalizeFeatures(row.features),
                    };
                },
                defaultPlanFeatures() {
                    return defaultPlanFeatures;
                },
                normalizeFeatures(raw) {
                    var source = raw && typeof raw === 'object' ? raw : {};
                    var metrics = Array.isArray(source.analytics_metrics) ? source.analytics_metrics.slice() : [];

                    return {
                        automation_enabled: !!source.automation_enabled,
                        analytics_exports_enabled: !!source.analytics_exports_enabled,
                        // Absent means granted, matching SubscriptionPlanFeatureCatalog::normalizeForForm().
                        document_exports_enabled: source.document_exports_enabled === undefined
                            ? true
                            : !!source.document_exports_enabled,
                        analytics_metrics: metrics.filter(function (key) {
                            return typeof key === 'string' && key !== '';
                        }),
                    };
                },
                planFeatureWarnings() {
                    var features = this.editPlanDraft.features || {};
                    var metrics = Array.isArray(features.analytics_metrics) ? features.analytics_metrics : [];
                    var warnings = [];

                    if (metrics.includes('reminders_sent') && !features.automation_enabled) {
                        warnings.push('WhatsApp reminders sent is granted but automation is off, so no reminders are sent and the card and chart will always show zero.');
                    }

                    metricDependencyPairs.forEach(function (pair) {
                        if (metrics.includes(pair[0]) !== metrics.includes(pair[1])) {
                            warnings.push('The key insight needs both "' + metricLabels[pair[0]] + '" and "' + metricLabels[pair[1]] + '". With only one granted, the insight will not show.');
                        }
                    });

                    return warnings;
                },
                isAnalyticsMetricSelected(key) {
                    var metrics = this.editPlanDraft.features?.analytics_metrics ?? [];
                    return metrics.includes(key);
                },
                toggleAnalyticsMetric(key) {
                    var metrics = Array.isArray(this.editPlanDraft.features.analytics_metrics)
                        ? this.editPlanDraft.features.analytics_metrics.slice()
                        : [];
                    var index = metrics.indexOf(key);

                    if (index >= 0) {
                        metrics.splice(index, 1);
                    } else {
                        metrics.push(key);
                    }

                    this.editPlanDraft.features.analytics_metrics = metrics;
                },
                resetEditPlanDraft() {
                    this.editingPlanIdLocal = null;
                    this.editPlanDraft = {
                        plan_id: '',
                        name: '',
                        price: '',
                        max_patients: 0,
                        max_storage_gb: 0,
                        desc: '',
                        is_active: true,
                        has_1_month: false,
                        has_12_month: false,
                        duration_days: '',
                        features: this.defaultPlanFeatures(),
                    };
                },
                openEditPlanModal(plan) {
                    if (!plan || plan.id === null || plan.id === undefined || plan.id === '') {
                        return;
                    }

                    this.editingPlanIdLocal = Number(plan.id);
                    this.editPlanDraft = this.mapRowToEditDraft(plan);
                    this.editModalOpen = true;
                },
                openEditPlanModalById(planId) {
                    var key = String(planId);
                    var plan = this.plansById[key] || this.plansById[planId] || null;

                    this.openEditPlanModal(plan);
                },
                closeEditPlanModal() {
                    if (this.planEditSubmitting) return;
                    this.editModalOpen = false;
                    this.resetEditPlanDraft();
                    wire.resetEditForm();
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
                    wire
                        .submitEditPlanFromClient(Number(this.editingPlanIdLocal), this.editPlanDraft)
                        .finally(() => { this.planEditSubmitting = false; });
                },
                mapAddonRowToEditDraft(row) {
                    return {
                        catalog_id: Number(row.id),
                        name: String(row.name ?? ''),
                        addon_key: String(row.addon_key ?? ''),
                        price: String(row.price ?? ''),
                        is_active: !!row.is_active,
                    };
                },
                resetEditAddonDraft() {
                    this.editingAddonIdLocal = null;
                    this.editAddonDraft = {
                        catalog_id: '',
                        name: '',
                        addon_key: '',
                        price: '',
                        is_active: true,
                    };
                },
                openEditAddonModal(addon) {
                    if (!addon || addon.id === null || addon.id === undefined || addon.id === '') {
                        return;
                    }

                    this.editingAddonIdLocal = Number(addon.id);
                    this.editAddonDraft = this.mapAddonRowToEditDraft(addon);
                    this.addonEditModalOpen = true;
                },
                closeEditAddonModal() {
                    if (this.addonEditSubmitting) return;
                    this.addonEditModalOpen = false;
                    this.resetEditAddonDraft();
                    wire.resetEditAddonForm();
                },
                closeEditAddonModalFromServer() {
                    this.addonEditModalOpen = false;
                    this.resetEditAddonDraft();
                },
                submitEditAddon(formEl) {
                    if (this.addonEditSubmitting) return;
                    if (!formEl || !formEl.reportValidity()) return;
                    if (!this.editingAddonIdLocal) return;
                    this.addonEditSubmitting = true;
                    wire
                        .submitEditAddonFromClient(Number(this.editingAddonIdLocal), {
                            price: this.editAddonDraft.price,
                            is_active: this.editAddonDraft.is_active,
                        })
                        .finally(() => { this.addonEditSubmitting = false; });
                },
            };
        };
    </script>
    @endscript

    <div
        class="subscription-plans-page"
        x-data="subscriptionPlansPage(
            @js($defaultPlanFeatures),
            @js($subscriptionPlanRowsById),
            @js(collect(\App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog::analyticsMetricOptions())->pluck('label', 'key')),
            @js(\App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog::METRIC_DEPENDENCY_PAIRS),
            $wire
        )"
        x-init="
            syncPlansById();
            const onPlansPayloadUpdated = () => syncPlansById();
            document.addEventListener('livewire:morph.updated', onPlansPayloadUpdated);
            document.addEventListener('livewire:navigated', onPlansPayloadUpdated);
        "
        x-on:close-add-subscription-plan-modal.window="createModalOpen = false"
        x-on:close-edit-subscription-plan-modal.window="closeEditPlanModalFromServer()"
        x-on:close-edit-addon-catalog-modal.window="closeEditAddonModalFromServer()"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen || addonEditModalOpen) ? 'hidden' : ''"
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
                @if ($hasAnyPlans)
                    <div class="subscription-plans-page__section-head subscription-plans-page__section-head--filters">
                        <div class="subscription-plans-page__filters-bar">
                            <select
                                id="plan-status-filter"
                                class="subscription-plans-page__select"
                                aria-label="Filter plans by status"
                                wire:model.live="statusFilter"
                            >
                                <option value="all">All statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>

                            <select
                                id="plan-billing-filter"
                                class="subscription-plans-page__select"
                                aria-label="Filter plans by billing period"
                                wire:model.live="billingPeriodFilter"
                            >
                                <option value="all">All billing periods</option>
                                <option value="1">1 month</option>
                                <option value="12">12 months</option>
                            </select>
                        </div>
                    </div>
                @endif

                @if (! $hasAnyPlans)
                    <x-ui.empty-state
                        title="No subscription plans yet"
                        description="Click Add plan to create the first tier."
                        icon="rectangle-stack"
                        aria-label="No subscription plans"
                    />
                @elseif (! $hasFilteredPlans)
                    <x-ui.empty-state
                        title="No plans match this filter"
                        description="Adjust the filters to see matching plans."
                        icon="funnel"
                        aria-live="polite"
                    />
                @else
                    <div class="subscription-plans-page__grid" id="subscription-plans-cards-grid">
                        @foreach ($this->plans as $plan)
                            @php
                                $isActive = (bool) $plan->is_active;
                                $stateClass = $isActive ? 'active' : 'inactive';
                                $stateBadge = $isActive ? 'success' : 'neutral';
                                $stateLabel = $isActive ? 'Active' : 'Inactive';
                            @endphp

                            <article
                                class="subscription-plans-page__plan subscription-plans-page__plan--{{ $stateClass }}"
                                aria-label="{{ $plan->name }} plan card"
                                wire:key="subscription-plan-card-{{ $plan->id }}"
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
                                        x-on:click.stop="openEditPlanModal(@js($planRowPayload($plan)))"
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

            @include('filament.admin.pages.partials.subscription-plans-addons-section')

            @if ($hasFilteredPlans)
                @php
                    $comparisonTiers = $this->plans
                        ->map(static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): string => (string) $plan->name)
                        ->values()
                        ->all();

                    $comparisonHighlight = $this->plans
                        ->first(static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): bool => (bool) $plan->is_active)
                        ?->name;

                    $comparisonRows = [
                        [
                            'feature' => 'Status',
                            'values' => $this->plans
                                ->map(static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): string => $plan->is_active ? 'Active' : 'Inactive')
                                ->values()
                                ->all(),
                        ],
                        [
                            'feature' => 'Price',
                            'values' => $this->plans
                                ->map(static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): string => $formatPrice($plan))
                                ->values()
                                ->all(),
                        ],
                        [
                            'feature' => 'Storage limit',
                            'values' => $this->plans
                                ->map(static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): string => $formatStorage((int) $plan->max_storage_mb))
                                ->values()
                                ->all(),
                        ],
                        [
                            'feature' => 'Max patients',
                            'values' => $this->plans
                                ->map(static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): string => 'Up to '.number_format((int) $plan->max_patients))
                                ->values()
                                ->all(),
                        ],
                        [
                            'feature' => '1 month',
                            'values' => $this->plans
                                ->map(static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): bool => (bool) $plan->has_1_month)
                                ->values()
                                ->all(),
                        ],
                        [
                            'feature' => '12 months',
                            'values' => $this->plans
                                ->map(static fn (\App\Domains\Subscriptions\Models\SubscriptionPlan $plan): bool => (bool) $plan->has_12_month)
                                ->values()
                                ->all(),
                        ],
                    ];
                @endphp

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

                    <x-ui.comparison-table
                        class="subscription-plans-page__comparison-table max-w-full"
                        :highlight="$comparisonHighlight"
                        :tiers="$comparisonTiers"
                        :rows="$comparisonRows"
                    />
                </section>
            @endif

    @include('filament.admin.pages.partials.add-subscription-plan-modal')
    @include('filament.admin.pages.partials.edit-subscription-plan-modal')
    @include('filament.admin.pages.partials.edit-addon-catalog-modal')
    </div>
</x-filament::page>
