<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/subscription-plans.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/plan-details.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/plan-modal.css') }}" rel="stylesheet">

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

    <div class="admin-page-shell">
        <div
            class="admin-page-shell__card plan-details-page"
            @if ($plan->subscriptions->isEmpty())
                x-data="{ deleteModalOpen: false, deletingInProgress: false }"
                x-on:keydown.escape.window="if (deleteModalOpen && !deletingInProgress) deleteModalOpen = false"
                x-on:plan-delete-rejected.window="deletingInProgress = false"
            @endif
        >
            <div class="plan-details-page__toolbar" aria-label="Plan actions">
                <button
                    type="button"
                    class="subscription-plans-page__edit-btn subscription-plans-page__edit-btn--{{ $plan->is_active ? 'active' : 'inactive' }}"
                    wire:click="openEditPlan"
                    wire:loading.attr="disabled"
                    wire:target="openEditPlan,updatePlan"
                >
                    <span wire:loading.remove wire:target="openEditPlan">Edit</span>
                    <span wire:loading wire:target="openEditPlan">Loading…</span>
                </button>
                @if ($plan->subscriptions->isEmpty())
                    <button
                        type="button"
                        class="plan-details-page__delete-btn plan-details-page__delete-btn--enabled"
                        @click.stop.prevent="deleteModalOpen = true"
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

            @if ($plan->subscriptions->isEmpty())
                <div
                    class="plan-modal__overlay"
                    :class="{
                        'plan-modal__overlay--visible': deleteModalOpen,
                        'plan-modal__overlay--busy': deleteModalOpen && deletingInProgress,
                    }"
                    role="presentation"
                    @click.self="if (!deletingInProgress) deleteModalOpen = false"
                >
                    <div
                        class="plan-modal__dialog plan-modal__dialog--narrow"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="plan-delete-modal-title"
                        x-bind:aria-busy="deletingInProgress ? 'true' : 'false'"
                        @click.stop
                    >
                        <div class="plan-modal__header">
                            <div>
                                <h2 id="plan-delete-modal-title" class="plan-modal__title">
                                    Delete subscription plan?
                                </h2>
                                <p class="plan-modal__subtitle">
                                    This will permanently remove
                                    <strong class="plan-modal__subtitle-strong">{{ $plan->name }}</strong>.
                                    This cannot be undone.
                                </p>
                            </div>
                            <button
                                type="button"
                                class="plan-modal__close"
                                aria-label="Close"
                                x-bind:disabled="deletingInProgress"
                                x-bind:aria-disabled="deletingInProgress ? 'true' : 'false'"
                                @click.stop.prevent="if (!deletingInProgress) deleteModalOpen = false"
                            >
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M18 6 6 18M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>

                        <div class="plan-modal__section plan-modal__section--flush-bottom">
                            <p class="plan-details-page__delete-modal-hint">
                                You can only delete a plan when no therapist subscriptions reference it. If deletion fails, refresh the page and try again.
                            </p>
                        </div>

                        <div class="plan-modal__footer">
                            <button
                                type="button"
                                class="plan-modal__btn plan-modal__btn--ghost"
                                x-bind:disabled="deletingInProgress"
                                @click.stop.prevent="if (!deletingInProgress) deleteModalOpen = false"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                class="plan-modal__btn plan-modal__btn--danger"
                                x-bind:disabled="deletingInProgress"
                                @click.stop="
                                    if (deletingInProgress) return;
                                    deletingInProgress = true;
                                    $wire.confirmDeletePlan().catch(() => { deletingInProgress = false })
                                "
                            >
                                <span x-show="!deletingInProgress">Delete plan</span>
                                <span x-show="deletingInProgress">Deleting…</span>
                            </button>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @include('filament.admin.SubscriptionPlansPage.EditPlan')

    <script src="{{ asset('js/filament/SubscriptionPlans/PlanValidationJS.js') }}"></script>
    <script src="{{ asset('js/filament/SubscriptionPlans/EditPlanJS.js') }}"></script>
</x-filament::page>
