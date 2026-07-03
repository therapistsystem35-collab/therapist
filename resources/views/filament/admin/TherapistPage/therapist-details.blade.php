@php
    $subscriptionVariant = match ($subscriptionStatus) {
        'Active' => 'success',
        'Trial', 'None' => 'neutral',
        default => 'danger',
    };

    $accountVariant = match ($accountStatus) {
        'Active' => 'success',
        default => 'danger',
    };

@endphp

<style>
    .tsd-bar-track {
        width: 100%; height: 8px; background: #e5e7eb;
        border-radius: 99px; overflow: hidden; margin-top: 8px;
    }
    .tsd-bar-fill { height: 100%; border-radius: 99px; transition: width 0.3s ease; }
    .tsd-bar-fill.normal  { background: #1a7abf; }
    .tsd-bar-fill.warning { background: #d97706; }
    .tsd-bar-fill.full    { background: #dc2626; }

    .tsd-badge {
        display: inline-block; padding: 2px 10px; border-radius: 99px;
        font-size: 11px; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase;
    }
    .tsd-badge.normal  { background: #f0fdf4; color: #16a34a; }
    .tsd-badge.warning { background: #fffbeb; color: #d97706; }
    .tsd-badge.full    { background: #fef2f2; color: #dc2626; }

    .tsd-stat-label {
        font-size: 11px; font-weight: 600; text-transform: uppercase;
        letter-spacing: 0.06em; color: #9ca3af; margin: 0 0 4px;
    }
    .tsd-stat-value { font-size: 14px; font-weight: 600; color: #111827; margin: 0; }

    @media (max-width: 640px) {
        .tsd-stats-row    { flex-direction: column; gap: 12px; }
        .tsd-section-header { flex-direction: column; align-items: flex-start; gap: 10px; }
    }
</style>

<x-filament::page>
    <div>
    @include('filament.shared.notify-toast')

    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/therapist-details.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/therapists.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/plan-details.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">
    <div
        x-data="{
            livewireId: @js($this->getId()),
            livewire() {
                return Livewire.find(this.livewireId);
            },
            adjustQuotaModalOpen: @entangle('showAdjustQuotaModal').live,
            storageStats: @entangle('storageStats').live,
            editModalOpen: false,
            editSubmitting: false,
            planSubscriptionModalOpen: false,
            manualDaysModalOpen: false,
            quotaLimitModalOpen: false,
            planSubscriptionSubmitting: false,
            manualDaysSubmitting: false,
            quotaLimitSubmitting: false,
            init() {
                if (!Alpine.store('therapistQuotaModal')) {
                    Alpine.store('therapistQuotaModal', {
                        open: false,
                        show() { this.open = true; },
                        hide() { this.open = false; },
                    });
                }
                this.$watch('adjustQuotaModalOpen', (value) => {
                    Alpine.store('therapistQuotaModal').open = value;
                });
            },
            submitEditTherapist(formEl) {
                if (this.editSubmitting) return;
                if (!formEl || !formEl.reportValidity()) return;
                const wire = this.livewire();
                if (!wire) { return; }
                const payload = Object.fromEntries(new FormData(formEl).entries());
                this.editSubmitting = true;
                wire.updateTherapistData(payload).finally(() => { this.editSubmitting = false; });
            },
            closeEditTherapistModal() {
                if (this.editSubmitting) return;
                this.editModalOpen = false;
                this.livewire().resetEditForm();
            },
            closeEditTherapistModalFromServer() {
                this.editModalOpen = false;
            },
            closePlanSubscriptionModal() {
                this.planSubscriptionModalOpen = false;
                this.planSubscriptionSubmitting = false;
                this.livewire().resetPlanSubscriptionForm();
            },
            closeManualDaysModal() {
                this.manualDaysModalOpen = false;
                this.manualDaysSubmitting = false;
                this.livewire().resetManualDaysForm();
            },
            closeQuotaLimitModal() {
                this.quotaLimitModalOpen = false;
                this.quotaLimitSubmitting = false;
                this.livewire().resetQuotaLimitForm();
            },
            submitQuotaLimitForm(formEl) {
                if (this.quotaLimitSubmitting) {
                    return;
                }

                if (!formEl || !formEl.reportValidity()) {
                    return;
                }

                const wire = this.livewire();

                if (!wire) {
                    return;
                }

                this.quotaLimitSubmitting = true;

                wire.submitQuotaLimit({
                    type: formEl.querySelector('#td-ql-type')?.value ?? 'patients',
                    nb: formEl.querySelector('#td-ql-nb')?.value ?? '',
                    note: formEl.querySelector('#td-ql-note')?.value ?? '',
                }).finally(() => {
                    this.quotaLimitSubmitting = false;
                });
            },
            submitManualDaysForm(formEl) {
                if (this.manualDaysSubmitting) {
                    return;
                }

                if (!formEl || !formEl.reportValidity()) {
                    return;
                }

                const wire = this.livewire();

                if (!wire) {
                    return;
                }

                this.manualDaysSubmitting = true;

                wire.submitManualDays({
                    days: formEl.querySelector('#td-md-days')?.value ?? '',
                    notes: formEl.querySelector('#td-md-notes')?.value ?? '',
                }).finally(() => {
                    this.manualDaysSubmitting = false;
                });
            },
            openAdjustStorageQuotaModal() {
                const wire = this.livewire();
                if (wire) {
                    wire.openAdjustQuotaModal();
                }
                Alpine.store('therapistQuotaModal').show();
            },
            storageFileCount() {
                return new Intl.NumberFormat().format(Number(this.storageStats?.file_count ?? 0));
            },
        }"
        x-on:close-edit-therapist-modal.window="closeEditTherapistModalFromServer()"
        x-on:close-plan-subscription-modal.window="closePlanSubscriptionModal()"
        x-on:close-manual-days-subscription-modal.window="closeManualDaysModal()"
        x-on:close-quota-limit-modal.window="closeQuotaLimitModal()"
        x-effect="document.body.style.overflow = (editModalOpen || adjustQuotaModalOpen || planSubscriptionModalOpen || manualDaysModalOpen || quotaLimitModalOpen) ? 'hidden' : ''"
    >
        <div class="admin-page-shell">
        <div class="admin-page-shell__card therapist-details">
            <header class="therapist-details__header">
                <div class="therapist-details__identity">
                    <div class="therapist-details__avatar" aria-hidden="true">
                        {{ $therapistAvatarInitials }}
                    </div>
                    <div class="therapist-details__identity-copy">
                        <h1 class="therapist-details__title">{{ $therapistName }}</h1>
                        <p class="therapist-details__email">{{ $therapistEmail }}</p>
                    </div>
                </div>

                <div class="therapist-details__header-right">
                    <div class="therapist-details__badges" aria-label="Therapist badges">
                        <span
                            wire:key="account-status-badge-{{ $isActive ? 'on' : 'off' }}"
                            class="admin-dashboard__badge admin-dashboard__badge--{{ $accountVariant }}"
                            title="Account status"
                        >
                            {{ $accountStatus }}
                        </span>
                        @if ($subscriptionPlan !== '' && $subscriptionStatus !== '')
                            <span
                                class="admin-dashboard__badge admin-dashboard__badge--{{ $subscriptionVariant }}"
                                title="Subscription"
                            >
                                {{ $subscriptionPlan }} · {{ $subscriptionStatus }}
                            </span>
                        @endif
                    </div>

                    <div class="therapist-details__quick-actions" aria-label="Quick actions">
                        <button
                            type="button"
                            class="therapist-details__btn therapist-details__btn--primary"
                            x-on:click="editModalOpen = true"
                        >
                            <span class="therapist-details__btn-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M12 20h9"/>
                                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                </svg>
                            </span>
                            Edit therapist
                        </button>

                        @if ($canResendActivationLink)
                            <button
                                type="button"
                                class="therapist-details__btn therapist-details__btn--secondary"
                                x-on:click="livewire().resendActivationLink()"
                                wire:loading.attr="disabled"
                                wire:target="resendActivationLink"
                            >
                                <span class="therapist-details__btn-inner">
                                    <span class="therapist-details__btn-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>
                                            <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
                                        </svg>
                                    </span>
                                    <x-loading.busy-button wire-target="resendActivationLink" idle-label="Resend activation link" busy-label="Sending…" />
                                </span>
                            </button>
                        @endif

                        <div class="therapist-details__account-toggle">
                            <span class="therapist-details__account-toggle-label">Account active</span>
                            @include('filament.admin.TherapistPage.partials.therapist-active-toggle-control', [
                                'therapistId' => $therapistId,
                                'isActive' => $isActive,
                            ])
                        </div>
                    </div>
                </div>
            </header>

            <section class="therapist-details__overview" aria-label="Overview cards">
                <article class="therapist-details__overview-card">
                    <p class="therapist-details__overview-label">Total patients</p>
                    <p class="therapist-details__overview-value">{{ $totalPatients }}</p>
                </article>

                <article class="therapist-details__overview-card">
                    <p class="therapist-details__overview-label">Current plan</p>
                    <p class="therapist-details__overview-value">{{ $subscriptionPlan !== '' ? $subscriptionPlan : '—' }}</p>
                </article>
            </section>

            <section class="therapist-details__grid" aria-label="Therapist details content">
                <article class="therapist-details__section-card">
                    <h2 class="therapist-details__section-title">Information</h2>
                    <div class="therapist-details__kv-grid">
                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Contact info</p>
                            <p class="therapist-details__kv-value">{{ $therapistEmail }}</p>
                            <p class="therapist-details__kv-sub">Official email for account and verification communication.</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Registration date</p>
                            <p class="therapist-details__kv-value">{{ $registrationDate !== '' ? $registrationDate : '—' }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Specialty / category</p>
                            <p class="therapist-details__kv-value">{{ $specialty !== '' ? $specialty : '—' }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Password</p>
                            <p class="therapist-details__kv-value">
                                <x-admin-masked-password-field :has-password="$therapistHasKnownPassword" />
                            </p>
                        </div>
                    </div>
                </article>

                <article class="therapist-details__section-card therapist-details__section-card--subscription">
                    <h2 class="therapist-details__section-title">Subscription</h2>

                    <div class="therapist-details__sub-grid">
                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Current plan</p>
                            <p class="therapist-details__kv-value">{{ $subscriptionPlan !== '' ? $subscriptionPlan : '—' }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Renewal date</p>
                            <p class="therapist-details__kv-value">{{ $renewalDate !== '' ? $renewalDate : '—' }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Status</p>
                            <p class="therapist-details__kv-value">
                                @if ($subscriptionStatus !== '')
                                    <span class="admin-dashboard__badge admin-dashboard__badge--{{ $subscriptionVariant }}">{{ $subscriptionStatus }}</span>
                                @else
                                    —
                                @endif
                            </p>
                        </div>
                    </div>

                    <article
                        class="therapist-details__sub-end therapist-details__sub-end--in-card therapist-details__sub-end--{{ $subscriptionEndsState }}"
                        aria-label="Subscription end date"
                    >
                        <span class="therapist-details__sub-end-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <rect x="3" y="4.5" width="18" height="16" rx="2.5"/>
                                <path d="M3 9.5h18M8 2.5v4M16 2.5v4"/>
                                <path d="M12 12.75v3.25M12 16h2.4"/>
                            </svg>
                        </span>
                        <div class="therapist-details__sub-end-body">
                            <p class="therapist-details__sub-end-label">Subscription ends</p>
                            @if ($subscriptionEndsState === 'none')
                                <p class="therapist-details__sub-end-value">No active subscription</p>
                                <p class="therapist-details__sub-end-sub">Assign a plan or add days to start the subscription window.</p>
                            @else
                                <p class="therapist-details__sub-end-value">{{ $subscriptionEndsAt }}</p>
                                <p class="therapist-details__sub-end-sub">
                                    @if ($subscriptionEndsState === 'expired')
                                        Expired {{ $subscriptionEndsAtHuman }}
                                    @else
                                        Ends {{ $subscriptionEndsAtHuman }}
                                    @endif
                                </p>
                            @endif
                        </div>
                        @if ($subscriptionEndsState !== 'none')
                            <span class="therapist-details__sub-end-badge">
                                @if ($subscriptionEndsState === 'expired')
                                    Expired
                                @elseif ($subscriptionDaysRemaining === 0)
                                    Ends today
                                @elseif ($subscriptionDaysRemaining === 1)
                                    1 day left
                                @else
                                    {{ $subscriptionDaysRemaining }} days left
                                @endif
                            </span>
                        @endif
                    </article>
                </article>
            </section>

            <div wire:key="therapist-storage-{{ $storageStatsVersion }}"
                 style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px;
                        padding:24px; margin-top:24px;">

                <div class="tsd-section-header"
                     style="display:flex; align-items:center; justify-content:space-between;
                            margin-bottom:20px;">
                    <h3 class="therapist-details__section-title" style="margin:0;">Storage</h3>
                    <button
                        type="button"
                        x-on:click="openAdjustStorageQuotaModal()"
                        style="font-size:13px; font-weight:500; color:#1a7abf; background:#ffffff;
                               border:1px solid #bfdbfe; border-radius:8px; padding:5px 14px;
                               cursor:pointer;">
                        Adjust quota
                    </button>
                </div>

                <div style="display:flex; align-items:center; gap:16px;">
                    <div style="flex:1;">
                        <div style="display:flex; align-items:center;
                                    justify-content:space-between; margin-bottom:4px;">
                            <span style="font-size:13px; color:#374151; font-weight:500;"
                                  x-text="storageStats?.used_label ?? @js($storageStats['used_label'])"></span>
                            <span style="font-size:13px; font-weight:700; color:#111827;"
                                  x-text="`${storageStats?.used_percent ?? @js($storageStats['used_percent'])}%`"></span>
                        </div>
                        <div class="tsd-bar-track">
                            <div x-bind:class="'tsd-bar-fill ' + (storageStats?.status ?? 'normal')"
                                 x-bind:style="`width: ${storageStats?.used_percent ?? 0}%;`">
                            </div>
                        </div>
                    </div>
                    <div style="flex-shrink:0;">
                        <span x-bind:class="'tsd-badge ' + (storageStats?.status ?? 'normal')"
                              x-text="(storageStats?.status ?? 'normal').toUpperCase()"></span>
                    </div>
                </div>

                <div class="tsd-stats-row"
                     style="display:flex; gap:32px; margin-top:20px; padding-top:16px;
                            border-top:1px solid #f3f4f6;">
                    <div>
                        <p class="tsd-stat-label">Storage limit</p>
                        <p class="tsd-stat-value"
                           x-text="storageStats?.quota_label ?? @js($storageStats['quota_label'] ?? '')"></p>
                    </div>
                    <div>
                        <p class="tsd-stat-label">Files</p>
                        <p class="tsd-stat-value" x-text="storageFileCount()"></p>
                    </div>
                    <div>
                        <p class="tsd-stat-label">Remaining</p>
                        <p class="tsd-stat-value"
                           x-text="storageStats?.remaining_label ?? @js($storageStats['remaining_label'])"></p>
                    </div>
                </div>
            </div>

            @include('filament.admin.TherapistPage.partials.therapist-quota-limits-section')

            @include('filament.admin.TherapistPage.partials.therapist-subscription-actions-section')
            @include('filament.admin.TherapistPage.partials.therapist-subscriptions-section')
        </div>
        </div>

    {{-- Edit Therapist Modal --}}
    @include('filament.admin.TherapistPage.EditTherapist')

    @include('filament.shared.adjust-storage-quota-modal', [
        'alpineStoreName' => 'therapistQuotaModal',
        'showProperty' => 'showAdjustQuotaModal',
        'inputProperty' => 'adjustQuotaInput',
        'errorProperty' => 'adjustQuotaError',
        'closeMethod' => 'closeAdjustQuotaModal',
        'saveMethod' => 'saveStorageQuota',
        'currentMb' => (int) $storageStats['quota_mb'],
        'therapistName' => $therapistName,
    ])

    @include('filament.admin.TherapistPage.partials.add-plan-subscription-modal')
    @include('filament.admin.TherapistPage.partials.add-manual-days-subscription-modal')
    @include('filament.admin.TherapistPage.partials.add-quota-limit-modal')

    @php
        $planSubscriptionJsPath = public_path('js/filament/Therapist/therapist-plan-subscription-form.js');
        $planSubscriptionJsVer = is_file($planSubscriptionJsPath) ? (string) filemtime($planSubscriptionJsPath) : (string) time();
    @endphp
    <script src="{{ asset('js/filament/Therapist/therapist-plan-subscription-form.js') }}?v={{ $planSubscriptionJsVer }}"></script>

    </div>
    </div>
</x-filament::page>
