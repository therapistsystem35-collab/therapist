<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/subscription-plans.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/plan-details.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    @php
        $plan = $this->planForDisplay();

        $planEditRow = \App\Filament\Admin\Pages\SubscriptionPlans::planToRowPayload($plan);

        $formatBillingPeriods = static function (\App\Domains\Subscriptions\Models\SubscriptionPlan $p): string {
            $periods = [];

            if ($p->has_1_month) {
                $periods[] = '1 month';
            }
            if ($p->has_3_month) {
                $periods[] = '3 months';
            }
            if ($p->has_6_month) {
                $periods[] = '6 months';
            }
            if ($p->has_12_month) {
                $periods[] = '12 months';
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

        $statusBadgeClasses = static function (mixed $status): string {
            $value = $status instanceof \App\Domains\Subscriptions\Enums\SubscriptionStatus
                ? $status->value
                : strtolower((string) $status);

            return 'plan-details-page__status-badge plan-details-page__status-badge--'.$value;
        };

        $formatDate = static function (?\Illuminate\Support\Carbon $date): string {
            return $date !== null ? $date->format('Y-m-d') : '—';
        };

        $formatDateTime = static function (?\Illuminate\Support\Carbon $dt): string {
            return $dt !== null ? $dt->format('Y-m-d H:i') : '—';
        };

        $notesPreview = static function (?string $notes): string {
            return $notes !== null && $notes !== '' ? \Illuminate\Support\Str::limit($notes, 80) : '—';
        };
    @endphp

    <div
        x-data="{
            editModalOpen: false,
            planEditSubmitting: false,
            deleteModalOpen: false,
            deleteConfirming: false,
            editingPlanIdLocal: {{ (int) $plan->id }},
            editPlanDraft: @js($planEditRow),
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
        x-on:close-edit-subscription-plan-modal.window="closeEditPlanModalFromServer()"
        x-on:close-delete-subscription-plan-modal.window="deleteModalOpen = false; deleteConfirming = false"
        x-effect="document.body.style.overflow = (editModalOpen || deleteModalOpen) ? 'hidden' : ''"
    >
    <div class="admin-page-shell">
        <div class="admin-page-shell__card plan-details-page">
            <div class="plan-details-page__toolbar" aria-label="Plan actions">
                <button
                    type="button"
                    class="subscription-plans-page__edit-btn subscription-plans-page__edit-btn--{{ $plan->is_active ? 'active' : 'inactive' }}"
                    x-on:click="openEditPlanModal()"
                >
                    Edit
                </button>
                @if ($plan->subscriptions->isEmpty())
                    <button
                        type="button"
                        class="plan-details-page__delete-btn plan-details-page__delete-btn--enabled"
                        x-on:click.stop="deleteModalOpen = true"
                        title="Delete this subscription plan"
                    >
                        Delete
                    </button>
                @else
                    <button
                        type="button"
                        class="plan-details-page__delete-btn plan-details-page__delete-btn--blocked"
                        disabled
                        aria-disabled="true"
                        title="Remove or reassign all subscriptions before deleting this plan."
                    >
                        Delete
                    </button>
                @endif
            </div>

            <section class="plan-details-page__section" aria-labelledby="plan-general-heading">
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
                            <p class="plan-details-page__info-value">{{ $plan->desc }}</p>
                        </div>
                    @endif
                </div>
            </section>

            <section class="plan-details-page__section" aria-labelledby="plan-subscriptions-heading">
                <h2 id="plan-subscriptions-heading" class="plan-details-page__section-title">Subscriptions</h2>

                @if ($plan->subscriptions->isEmpty())
                    <p class="plan-details-page__empty">No subscriptions use this plan yet.</p>
                @else
                    <div class="plan-details-page__table-wrap">
                        <table class="plan-details-page__table">
                            <thead>
                                <tr>
                                    <th>Therapist</th>
                                    <th>Status</th>
                                    <th>Start date</th>
                                    <th>End date</th>
                                    <th>Renewal date</th>
                                    <th>Auto-renew</th>
                                    <th>Trial ends</th>
                                    <th>Cancelled at</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($plan->subscriptions as $sub)
                                    @php
                                        $statusValue = $sub->status instanceof \App\Domains\Subscriptions\Enums\SubscriptionStatus
                                            ? $sub->status->value
                                            : strtolower((string) $sub->status);
                                        $notesRaw = $sub->notes;
                                        $notesCell = $notesPreview($notesRaw);
                                    @endphp
                                    <tr>
                                        <td>
                                            @if ($sub->therapist !== null)
                                                <span>{{ $sub->therapist->fullName() }}</span>
                                                <span class="plan-details-page__therapist-email">{{ $sub->therapist->email }}</span>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td>
                                            <span class="{{ $statusBadgeClasses($sub->status) }}" title="{{ $statusValue }}">
                                                {{ ucfirst($statusValue) }}
                                            </span>
                                        </td>
                                        <td>{{ $formatDate($sub->start_date) }}</td>
                                        <td>{{ $formatDate($sub->end_date) }}</td>
                                        <td>{{ $formatDate($sub->renewal_date) }}</td>
                                        <td>{{ $sub->auto_renew ? 'Yes' : 'No' }}</td>
                                        <td>{{ $formatDateTime($sub->trial_ends_at) }}</td>
                                        <td>{{ $formatDateTime($sub->cancelled_at) }}</td>
                                        <td title="{{ $notesRaw ?? '' }}">{{ $notesCell }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

        </div>
    </div>

    <div wire:ignore>
        @include('filament.admin.pages.partials.edit-subscription-plan-modal')
        @if ($plan->subscriptions->isEmpty())
            @include('filament.admin.pages.partials.delete-subscription-plan-confirm')
        @endif
    </div>
    </div>
</x-filament::page>
