<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/subscription-plans.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/plan-details.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    @php
        $plan = $this->planForDisplay();

        $formatPlanPrice = static function (\App\Domains\Subscriptions\Models\SubscriptionPlan $p): string {
            $amount = (float) $p->price;
            $currency = $p->currency ?? 'USD';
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

        $billingCycleLabel = static function (\App\Domains\Subscriptions\Models\SubscriptionPlan $p): string {
            $cycle = $p->billing_cycle;
            if ($cycle instanceof \App\Domains\Subscriptions\Enums\BillingCycle) {
                return $cycle->label();
            }

            return ucfirst((string) $cycle);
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
            openEditPlanSubmitting: false,
            deleteModalOpen: false,
            deleteConfirming: false,
            runWire(flag, callback) {
                return window.tlRunWire(this, flag, callback);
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
        x-on:close-edit-subscription-plan-modal.window="editModalOpen = false"
        x-on:close-delete-subscription-plan-modal.window="deleteModalOpen = false; deleteConfirming = false"
        x-effect="document.body.style.overflow = (editModalOpen || deleteModalOpen) ? 'hidden' : ''"
    >
    <div class="admin-page-shell">
        <div class="admin-page-shell__card plan-details-page">
            <div class="plan-details-page__toolbar" aria-label="Plan actions">
                <button
                    type="button"
                    class="subscription-plans-page__edit-btn subscription-plans-page__edit-btn--{{ $plan->is_active ? 'active' : 'inactive' }}"
                    x-bind:disabled="openEditPlanSubmitting"
                    x-on:click="runWire('openEditPlanSubmitting', () => $wire.openEditPlan().then(() => { editModalOpen = true; }))"
                >
                    <x-loading.busy-button alpine-busy="openEditPlanSubmitting" idle-label="Edit" busy-label="Loading…" />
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
                        <p class="plan-details-page__info-label">Billing cycle</p>
                        <p class="plan-details-page__info-value">{{ $billingCycleLabel($plan) }}</p>
                    </div>
                    <div class="plan-details-page__info">
                        <p class="plan-details-page__info-label">Currency</p>
                        <p class="plan-details-page__info-value">{{ $plan->currency ?? 'USD' }}</p>
                    </div>
                    <div class="plan-details-page__info">
                        <p class="plan-details-page__info-label">Status</p>
                        <p class="plan-details-page__info-value">{{ $plan->is_active ? 'Active' : 'Inactive' }}</p>
                    </div>
                    <div class="plan-details-page__info">
                        <p class="plan-details-page__info-label">Sort order</p>
                        <p class="plan-details-page__info-value">{{ number_format((int) $plan->sort_order) }}</p>
                    </div>
                    <div class="plan-details-page__info">
                        <p class="plan-details-page__info-label">Max patients</p>
                        <p class="plan-details-page__info-value">{{ number_format((int) $plan->max_patients) }}</p>
                    </div>
                    <div class="plan-details-page__info">
                        <p class="plan-details-page__info-label">Max documents</p>
                        <p class="plan-details-page__info-value">{{ number_format((int) $plan->max_documents) }}</p>
                    </div>
                    <div class="plan-details-page__info">
                        <p class="plan-details-page__info-label">Max templates</p>
                        <p class="plan-details-page__info-value">{{ number_format((int) $plan->max_templates) }}</p>
                    </div>
                    <div class="plan-details-page__info">
                        <p class="plan-details-page__info-label">Storage limit</p>
                        <p class="plan-details-page__info-value">{{ $formatStorage((int) $plan->max_storage_mb) }}</p>
                    </div>
                    <div class="plan-details-page__info">
                        <p class="plan-details-page__info-label">Workout sessions / month</p>
                        <p class="plan-details-page__info-value">{{ number_format((int) $plan->max_workout_sessions_per_month) }}</p>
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

    @include('filament.admin.pages.partials.edit-subscription-plan-modal')
    @if ($plan->subscriptions->isEmpty())
        @include('filament.admin.pages.partials.delete-subscription-plan-confirm')
    @endif
    </div>
</x-filament::page>
