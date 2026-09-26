<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/subscription-plans.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Admin/Pages/plan-details.css') }}" rel="stylesheet">
    @endpush

    @php
        $plan = $this->planForDisplay();

        $planEditRow = \App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper::planToRowPayload($plan);

        $formatBillingPeriods = static function (\App\Domains\Subscriptions\Models\SubscriptionPlan $p): string {
            $periods = [];

            if ($p->has_1_month) {
                $periods[] = '1 month';
            }
            if ($p->has_12_month) {
                $periods[] = '12 months';
            }

            if ($p->duration_days !== null && (int) $p->duration_days > 0) {
                $periods[] = ((int) $p->duration_days).' days';
            }

            return $periods !== [] ? implode(', ', $periods) : 'None selected';
        };

        $formatPlanPrice = static function (\App\Domains\Subscriptions\Models\SubscriptionPlan $p): string {
            $amount = (float) $p->price;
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

        $formatMoney = static function (mixed $amount): string {
            $value = (float) $amount;

            return '$'.(($value === floor($value)) ? number_format($value, 0) : number_format($value, 2));
        };

        $formatDiscountSnapshot = static function (?array $snapshot): string {
            if ($snapshot === null || $snapshot === []) {
                return 'None';
            }

            $type = $snapshot['discount_type'] ?? null;
            $value = (float) ($snapshot['discount_value'] ?? 0);

            if ($type === 'percentage') {
                return rtrim(rtrim(number_format($value, 2), '0'), '.').'%';
            }

            return '$'.(($value === floor($value)) ? number_format($value, 0) : number_format($value, 2));
        };

        $formatDate = static function (?\Illuminate\Support\Carbon $date): string {
            return $date !== null ? $date->format('Y-m-d') : '—';
        };

        $formatDateTime = static function (?\Illuminate\Support\Carbon $dt): string {
            return $dt !== null ? $dt->format('Y-m-d H:i') : '—';
        };

        $truncateCell = static function (?string $text, int $limit): array {
            if ($text === null || trim($text) === '') {
                return ['text' => '—', 'title' => ''];
            }

            $full = trim($text);
            $display = \Illuminate\Support\Str::limit($full, $limit, '...');

            return [
                'text' => $display,
                'title' => $display !== $full ? $full : '',
            ];
        };

        $subscriptionsById = [];

        foreach ($plan->subscriptions as $sub) {
            $planName = $sub->plan?->name
                ?? (is_array($sub->plan_json) ? ($sub->plan_json['name'] ?? '—') : '—');

            $subscriptionsById[(string) $sub->id] = [
                'id' => (int) $sub->id,
                'therapist_name' => ($name = $sub->therapist?->fullName() ?? '') !== '' ? $name : '—',
                'therapist_email' => ($sub->therapist?->email ?? '') !== '' ? $sub->therapist->email : '—',
                'plan_name' => $planName !== '' ? $planName : '—',
                'total_price' => $formatMoney($sub->total_price),
                'discount' => $formatDiscountSnapshot($sub->discount_json),
                'created_at' => $formatDateTime($sub->created_at),
                'cancelled_at' => $formatDateTime($sub->cancelled_at),
                'notes' => ($sub->notes !== null && $sub->notes !== '') ? $sub->notes : '—',
            ];
        }
    @endphp

    <script
        type="application/json"
        id="admin-plan-subscriptions-payload"
        wire:key="admin-plan-subscriptions-{{ $plan->id }}-{{ count($subscriptionsById) }}-{{ implode('-', array_keys($subscriptionsById)) }}"
    >@json($subscriptionsById)</script>

    <div
        class="plan-details-page"
        x-data="{
            editModalOpen: false,
            planEditSubmitting: false,
            deleteModalOpen: false,
            deleteConfirming: false,
            viewSubscriptionOpen: false,
            viewingSubscription: null,
            subscriptionsById: @js($subscriptionsById),
            syncSubscriptionsById() {
                var el = document.getElementById('admin-plan-subscriptions-payload');
                if (!el || !el.textContent) {
                    return;
                }
                try {
                    this.subscriptionsById = JSON.parse(el.textContent);
                } catch (error) {
                    // keep existing map
                }
            },
            discountCreateModalOpen: false,
            discountCreateSubmitting: false,
            viewDiscountOpen: false,
            viewingDiscount: null,
            editingPlanIdLocal: {{ (int) $plan->id }},
            editPlanDraft: @js($planEditRow),
            openViewSubscription(id) {
                const row = this.subscriptionsById[String(id)] || this.subscriptionsById[id];
                if (!row) {
                    return;
                }
                this.viewingSubscription = row;
                this.viewSubscriptionOpen = true;
            },
            closeViewSubscriptionModal() {
                this.viewSubscriptionOpen = false;
                this.viewingSubscription = null;
            },
            openViewDiscount(row) {
                if (!row) {
                    return;
                }
                this.viewingDiscount = row;
                this.viewDiscountOpen = true;
            },
            closeViewDiscountModal() {
                this.viewDiscountOpen = false;
                this.viewingDiscount = null;
            },
            discountToggleOpen: false,
            discountToggling: false,
            pendingDiscount: null,
            toggleBlocked: false,
            toggleBlockReason: '',
            openToggleDiscount(row, hasActive) {
                if (!row) {
                    return;
                }
                this.pendingDiscount = row;
                this.toggleBlockReason = '';
                // Activating an inactive discount is blocked when it is expired or another active discount exists.
                if (!row.is_active) {
                    if (row.is_expired) {
                        this.toggleBlockReason = 'This discount has expired. Update its expiry date before activating it.';
                    } else if (hasActive) {
                        this.toggleBlockReason = 'Another discount is already active for this plan. Deactivate it first.';
                    }
                }
                this.toggleBlocked = this.toggleBlockReason !== '';
                this.discountToggleOpen = true;
            },
            async confirmToggleDiscount() {
                if (this.discountToggling || !this.pendingDiscount || this.toggleBlocked) {
                    return;
                }
                this.discountToggling = true;
                try {
                    await $wire.setDiscountActive(Number(this.pendingDiscount.id), !this.pendingDiscount.is_active);
                } finally {
                    this.discountToggling = false;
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
                };
            },
            openEditPlanModal() {
                this.editingPlanIdLocal = Number(@js((int) $plan->id));
                this.editPlanDraft = this.mapRowToEditDraft(@js($planEditRow));
                this.editModalOpen = true;
            },
            closeEditPlanModal() {
                if (this.planEditSubmitting) {
                    return;
                }

                this.editModalOpen = false;
                this.editPlanDraft = this.mapRowToEditDraft(@js($planEditRow));
                $wire.resetEditForm();
            },
            closeEditPlanModalFromServer() {
                this.editModalOpen = false;
                this.editPlanDraft = this.mapRowToEditDraft(@js($planEditRow));
            },
            submitEditPlan(formEl) {
                if (this.planEditSubmitting) {
                    return;
                }

                if (!formEl || !formEl.reportValidity()) {
                    return;
                }

                if (!this.editingPlanIdLocal) {
                    return;
                }

                this.planEditSubmitting = true;
                $wire
                    .submitEditPlanFromClient(Number(this.editingPlanIdLocal), this.editPlanDraft)
                    .finally(() => { this.planEditSubmitting = false; });
            },
            async confirmDeletePlan() {
                if (this.deleteConfirming) {
                    return;
                }
                this.deleteConfirming = true;
                try {
                    await $wire.confirmDeletePlan();
                } finally {
                    this.deleteConfirming = false;
                }
            },
        }"
        x-init="
            syncSubscriptionsById();
            const onSubscriptionsPayloadUpdated = () => syncSubscriptionsById();
            document.addEventListener('livewire:morph.updated', onSubscriptionsPayloadUpdated);
            document.addEventListener('livewire:navigated', onSubscriptionsPayloadUpdated);
        "
        x-on:close-edit-subscription-plan-modal.window="closeEditPlanModalFromServer()"
        x-on:close-delete-subscription-plan-modal.window="deleteModalOpen = false; deleteConfirming = false"
        x-on:close-add-discount-modal.window="discountCreateModalOpen = false"
        x-on:close-toggle-discount-modal.window="discountToggleOpen = false; discountToggling = false; pendingDiscount = null; toggleBlocked = false; toggleBlockReason = ''"
        x-effect="document.body.style.overflow = (editModalOpen || deleteModalOpen || viewSubscriptionOpen || discountCreateModalOpen || viewDiscountOpen || discountToggleOpen) ? 'hidden' : ''"
    >
            <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

            <x-ui.admin-page-header
                :title="$plan->name"
                subtitle="Review limits, pricing, subscriptions, and discounts for this plan."
            >
                <x-slot:actions>
                    <div class="plan-details-page__header-actions admin-page-actions" aria-label="Plan actions">
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                            x-on:click="openEditPlanModal()"
                        >
                            <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Edit</span>
                        </button>
                        @if ($plan->subscriptions->isEmpty())
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit"
                                x-on:click.stop="deleteModalOpen = true"
                                title="Delete this subscription plan"
                            >
                                <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Delete</span>
                            </button>
                        @else
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit"
                                disabled
                                aria-disabled="true"
                                title="Remove or reassign all subscriptions before deleting this plan."
                            >
                                <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Delete</span>
                            </button>
                        @endif
                    </div>
                </x-slot:actions>
            </x-ui.admin-page-header>

            <section class="plan-details-page__section" aria-labelledby="plan-general-heading">
                <article class="plan-details-page__section-card">
                    <h2 id="plan-general-heading" class="plan-details-page__section-title">General information</h2>
                    <div class="plan-details-page__info-grid">
                        <div class="plan-details-page__info">
                            <p class="plan-details-page__info-label">Plan name</p>
                            <p class="plan-details-page__info-value">{{ $plan->name }}</p>
                        </div>
                        <div class="plan-details-page__info">
                            <p class="plan-details-page__info-label">Price</p>
                            <p class="plan-details-page__info-value">{{ $formatPlanPrice($plan) }}</p>
                        </div>
                        <div class="plan-details-page__info">
                            <p class="plan-details-page__info-label">Status</p>
                            <p class="plan-details-page__info-value">{{ $plan->is_active ? 'Active' : 'Inactive' }}</p>
                        </div>
                        <div class="plan-details-page__info">
                            <p class="plan-details-page__info-label">Max patients</p>
                            <p class="plan-details-page__info-value">{{ number_format((int) $plan->max_patients) }}</p>
                        </div>
                        <div class="plan-details-page__info">
                            <p class="plan-details-page__info-label">Storage limit</p>
                            <p class="plan-details-page__info-value">{{ $formatStorage((int) $plan->max_storage_mb) }}</p>
                        </div>
                        <div class="plan-details-page__info">
                            <p class="plan-details-page__info-label">Billing periods</p>
                            <p class="plan-details-page__info-value">{{ $formatBillingPeriods($plan) }}</p>
                        </div>
                        @if ($plan->desc !== null && $plan->desc !== '')
                            <div class="plan-details-page__info plan-details-page__desc-block">
                                <p class="plan-details-page__info-label">Description</p>
                                <p class="plan-details-page__info-value plan-details-page__info-value--clamp" title="{{ $plan->desc }}">{{ $plan->desc }}</p>
                            </div>
                        @endif
                    </div>
                </article>
            </section>

            <section class="plan-details-page__section" aria-labelledby="plan-subscriptions-heading">
                <h2 id="plan-subscriptions-heading" class="plan-details-page__section-title">Subscriptions</h2>

                @if ($plan->subscriptions->isEmpty())
                    <x-ui.empty-state
                        title="No subscriptions yet"
                        description="No subscriptions use this plan yet."
                        icon="clipboard-document-list"
                        size="compact"
                    />
                @else
                    <div class="plan-details-page__table-wrap">
                        <table class="plan-details-page__table">
                            <thead>
                                <tr>
                                    <th class="plan-details-page__col-therapist">Therapist</th>
                                    <th class="plan-details-page__col-status">Total price</th>
                                    <th class="plan-details-page__col-date">Created</th>
                                    <th class="plan-details-page__col-actions">Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($plan->subscriptions as $sub)
                                    @php
                                        $therapistName = $truncateCell($sub->therapist?->fullName() ?? '', 28);
                                        $therapistEmail = $truncateCell($sub->therapist?->email, 36);
                                    @endphp
                                    <tr>
                                        <td class="plan-details-page__col-therapist">
                                            @if ($sub->therapist !== null)
                                                <span
                                                    class="plan-details-page__cell-text"
                                                    @if ($therapistName['title'] !== '') title="{{ $therapistName['title'] }}" @endif
                                                >{{ $therapistName['text'] }}</span>
                                                <span
                                                    class="plan-details-page__therapist-email plan-details-page__cell-text"
                                                    @if ($therapistEmail['title'] !== '') title="{{ $therapistEmail['title'] }}" @endif
                                                >{{ $therapistEmail['text'] }}</span>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="plan-details-page__col-status">
                                            <span class="plan-details-page__cell-text">{{ $formatMoney($sub->total_price) }}</span>
                                        </td>
                                        <td class="plan-details-page__col-date">
                                            <span class="plan-details-page__cell-text">{{ $formatDateTime($sub->created_at) }}</span>
                                        </td>
                                        <td class="plan-details-page__col-actions">
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--edit"
                                                title="View full subscription details"
                                                aria-label="View full subscription details"
                                                x-on:click.stop.prevent="openViewSubscription({{ (int) $sub->id }})"
                                            >
                                                <x-physio.icon name="eye" class="pcd-icon" aria-hidden="true" />
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="plan-details-page__section" aria-labelledby="plan-discounts-heading">
                <div class="plan-details-page__section-head">
                    <h2 id="plan-discounts-heading" class="plan-details-page__section-title">Discounts</h2>
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                        @if ($discountHasActive)
                            disabled
                            aria-disabled="true"
                            title="This plan already has an active discount. Deactivate it before creating a new one."
                        @else
                            x-on:click="discountCreateModalOpen = true"
                        @endif
                    >
                        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">Add discount</span>
                    </button>
                </div>

                @if ($discountHasActive)
                    <p class="plan-details-page__notice">
                        This plan already has an active discount. Deactivate it before creating or activating another.
                    </p>
                @endif

                <div class="plan-details-page__filters" role="search">
                    <label class="plan-details-page__filter-field">
                        <span class="plan-details-page__filter-label">Type</span>
                        <select class="plan-details-page__filter-input" wire:model.live="discountTypeFilter">
                            <option value="all">All types</option>
                            @foreach ($discountTypeOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="plan-details-page__filter-field">
                        <span class="plan-details-page__filter-label">Status</span>
                        <select class="plan-details-page__filter-input" wire:model.live="discountStatusFilter">
                            <option value="all">All</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </label>
                </div>

                @if (count($discountRows) === 0)
                    <x-ui.empty-state
                        :title="$discountTotalForPlan === 0 ? 'No discounts yet' : 'No discounts match the current filters'"
                        :description="$discountTotalForPlan === 0 ? 'No discounts created for this plan yet.' : 'Try adjusting or clearing your filters.'"
                        icon="tag"
                        size="compact"
                    />
                @else
                    <div class="plan-details-page__table-wrap">
                        <table class="plan-details-page__table">
                            <thead>
                                <tr>
                                    <th class="plan-details-page__col-type">Type</th>
                                    <th class="plan-details-page__col-value">Value</th>
                                    <th class="plan-details-page__col-status">Status</th>
                                    <th class="plan-details-page__col-date">Expiry</th>
                                    <th class="plan-details-page__col-actions">Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($discountRows as $row)
                                    <tr wire:key="discount-{{ $row['id'] }}">
                                        <td class="plan-details-page__col-type">
                                            <span class="plan-details-page__cell-text" title="{{ $row['type_label'] }}">{{ $row['type_label'] }}</span>
                                        </td>
                                        <td class="plan-details-page__col-value">
                                            <span class="plan-details-page__cell-text" title="{{ $row['value'] }}">{{ $row['value'] }}</span>
                                        </td>
                                        <td class="plan-details-page__col-status">
                                            <button
                                                type="button"
                                                class="plan-details-page__toggle plan-details-page__toggle--{{ $row['is_active'] ? 'on' : 'off' }}"
                                                role="switch"
                                                aria-checked="{{ $row['is_active'] ? 'true' : 'false' }}"
                                                title="{{ $row['is_active'] ? 'Deactivate discount' : 'Activate discount' }}"
                                                x-on:click.stop.prevent="openToggleDiscount(@js($row), {{ $discountHasActive ? 'true' : 'false' }})"
                                            >
                                                <span class="plan-details-page__toggle-track" aria-hidden="true">
                                                    <span class="plan-details-page__toggle-thumb"></span>
                                                </span>
                                                <span class="plan-details-page__toggle-text">{{ $row['is_active'] ? 'On' : 'Off' }}</span>
                                            </button>
                                        </td>
                                        <td class="plan-details-page__col-date">
                                            <span class="plan-details-page__cell-text" title="{{ $row['expiry_date'] }}">{{ $row['expiry_date'] }}</span>
                                        </td>
                                        <td class="plan-details-page__col-actions">
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--edit"
                                                title="View full discount details"
                                                aria-label="View full discount details"
                                                x-on:click.stop.prevent="openViewDiscount(@js($row))"
                                            >
                                                <x-physio.icon name="eye" class="pcd-icon" aria-hidden="true" />
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

    @include('filament.admin.pages.partials.add-discount-modal')

    <div wire:ignore>
        @include('filament.admin.pages.partials.edit-subscription-plan-modal')
        @include('filament.admin.pages.partials.view-subscription-modal')
        @include('filament.admin.pages.partials.view-discount-modal')
        @include('filament.admin.pages.partials.toggle-discount-status-confirm')
        @if ($plan->subscriptions->isEmpty())
            @include('filament.admin.pages.partials.delete-subscription-plan-confirm')
        @endif
    </div>
    </div>
</x-filament::page>
