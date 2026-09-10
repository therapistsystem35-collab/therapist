@php
    $subscriptionVariant = match ($subscriptionStatus) {
        'Active' => 'success',
        'Trial', 'None' => 'neutral',
        default => 'danger',
    };

    $therapistDetailsCssVer = @filemtime(public_path('css/filament/Admin/Pages/therapist-details.css')) ?: time();
    $therapistsCssVer = @filemtime(public_path('css/filament/Admin/Pages/therapists.css')) ?: time();
    $planDetailsCssVer = @filemtime(public_path('css/filament/Admin/Pages/plan-details.css')) ?: time();
@endphp

<x-filament::page>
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

    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/therapist-details.css') }}?v={{ $therapistDetailsCssVer }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Admin/Pages/therapists.css') }}?v={{ $therapistsCssVer }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Admin/Pages/plan-details.css') }}?v={{ $planDetailsCssVer }}" rel="stylesheet">
    @endpush
    <div
        class="therapist-details"
        x-data="{
            livewireId: @js($this->getId()),
            therapistId: @js($this->therapistId),
            accountActive: @js($isActive),
            accountStatusLabel: @js($accountStatus),
            accountToggleSubmitting: false,
            livewire() {
                return Livewire.find(this.livewireId);
            },
            syncAccountStatusFromWire() {
                const wire = this.livewire();
                if (!wire) {
                    return;
                }

                this.accountActive = Boolean(wire.isActive);
                this.accountStatusLabel = wire.accountStatus ?? (this.accountActive ? 'Active' : 'Suspended');
            },
            toggleAccountActive() {
                if (this.accountToggleSubmitting) {
                    return;
                }

                const wire = this.livewire();
                if (!wire || !this.therapistId) {
                    return;
                }

                const nextActive = !this.accountActive;
                this.accountActive = nextActive;
                this.accountStatusLabel = nextActive ? 'Active' : 'Suspended';
                this.accountToggleSubmitting = true;

                wire.setTherapistActive(this.therapistId, nextActive)
                    .then(() => this.syncAccountStatusFromWire())
                    .catch(() => {
                        this.accountActive = !nextActive;
                        this.accountStatusLabel = this.accountActive ? 'Active' : 'Suspended';
                    })
                    .finally(() => {
                        this.accountToggleSubmitting = false;
                    });
            },
            adjustQuotaModalOpen: @entangle('showAdjustQuotaModal').live,
            storageStats: @entangle('storageStats').live,
            editModalOpen: false,
            editSubmitting: false,
            planSubscriptionModalOpen: false,
            manualDaysModalOpen: false,
            referralGiftModalOpen: false,
            quotaLimitModalOpen: false,
            removeQuotaLimitModalOpen: false,
            exportModalOpen: false,
            planSubscriptionSubmitting: false,
            manualDaysSubmitting: false,
            referralGiftSubmitting: false,
            quotaLimitSubmitting: false,
            removeQuotaLimitSubmitting: false,
            pendingRemoveQuotaLimitLabel: '',
            exportSubmitting: false,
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
            async confirmExportTherapist() {
                if (this.exportSubmitting) return;
                this.exportSubmitting = true;
                try {
                    await this.livewire().confirmExportTherapist();
                } finally {
                    this.exportSubmitting = false;
                    this.exportModalOpen = false;
                }
            },
            closeExportModal() {
                if (this.exportSubmitting) return;
                this.exportModalOpen = false;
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
            closeReferralGiftModal() {
                this.referralGiftModalOpen = false;
                this.referralGiftSubmitting = false;
                this.livewire().resetReferralGiftForm();
            },
            closeQuotaLimitModal() {
                this.quotaLimitModalOpen = false;
                this.quotaLimitSubmitting = false;
                this.livewire().resetQuotaLimitForm();
            },
            openRemoveQuotaLimitModal(detail) {
                if (this.removeQuotaLimitSubmitting) {
                    return;
                }

                const wire = this.livewire();

                if (!wire) {
                    return;
                }

                wire.set('pendingRemoveQuotaLimitId', detail?.id ?? null);
                this.pendingRemoveQuotaLimitLabel = detail?.label ?? '';
                this.removeQuotaLimitModalOpen = true;
            },
            closeRemoveQuotaLimitModal() {
                if (this.removeQuotaLimitSubmitting) {
                    return;
                }

                this.removeQuotaLimitModalOpen = false;
                this.pendingRemoveQuotaLimitLabel = '';
                const wire = this.livewire();

                if (wire) {
                    wire.set('pendingRemoveQuotaLimitId', null);
                    wire.set('pendingRemoveQuotaLimitLabel', '');
                }
            },
            async confirmRemoveQuotaLimit() {
                if (this.removeQuotaLimitSubmitting) {
                    return;
                }

                const wire = this.livewire();

                if (!wire) {
                    return;
                }

                this.removeQuotaLimitSubmitting = true;

                try {
                    await wire.removeQuotaLimit();
                } finally {
                    this.removeQuotaLimitSubmitting = false;
                }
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
                }).then(() => this.syncSubscriptionSummaryFromWire())
                    .finally(() => {
                        this.manualDaysSubmitting = false;
                    });
            },
            submitReferralGiftForm(formEl) {
                if (this.referralGiftSubmitting) {
                    return;
                }

                if (!formEl || !formEl.reportValidity()) {
                    return;
                }

                const wire = this.livewire();

                if (!wire) {
                    return;
                }

                this.referralGiftSubmitting = true;

                wire.submitReferralGift({
                    notes: formEl.querySelector('#td-rg-notes')?.value ?? '',
                }).then(() => this.syncSubscriptionSummaryFromWire())
                    .finally(() => {
                        this.referralGiftSubmitting = false;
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
            subscriptionSummary: {
                plan: @js($subscriptionPlan),
                status: @js($subscriptionStatus),
                renewalDate: @js($renewalDate),
                endsAt: @js($subscriptionEndsAt),
                endsAtHuman: @js($subscriptionEndsAtHuman),
                daysRemaining: @js($subscriptionDaysRemaining),
                endsState: @js($subscriptionEndsState),
            },
            syncSubscriptionSummaryFromWire() {
                const wire = this.livewire();
                if (!wire) {
                    return;
                }

                this.subscriptionSummary = {
                    plan: wire.subscriptionPlan ?? '',
                    status: wire.subscriptionStatus ?? '',
                    renewalDate: wire.renewalDate ?? '',
                    endsAt: wire.subscriptionEndsAt ?? '',
                    endsAtHuman: wire.subscriptionEndsAtHuman ?? '',
                    daysRemaining: wire.subscriptionDaysRemaining ?? null,
                    endsState: wire.subscriptionEndsState ?? 'none',
                };
            },
            subscriptionStatusVariant() {
                const status = this.subscriptionSummary.status;
                if (status === 'Active') {
                    return 'success';
                }
                if (status === 'Trial' || status === 'None') {
                    return 'neutral';
                }

                return 'danger';
            },
            subscriptionEndsSubtext() {
                if (this.subscriptionSummary.endsState === 'expired') {
                    return `Expired ${this.subscriptionSummary.endsAtHuman}`;
                }

                return `Ends ${this.subscriptionSummary.endsAtHuman}`;
            },
            subscriptionEndsBadgeLabel() {
                const daysRemaining = this.subscriptionSummary.daysRemaining;
                if (this.subscriptionSummary.endsState === 'expired') {
                    return 'Expired';
                }
                if (daysRemaining === 0) {
                    return 'Ends today';
                }
                if (daysRemaining === 1) {
                    return '1 day left';
                }
                if (daysRemaining !== null && daysRemaining !== undefined) {
                    return `${daysRemaining} days left`;
                }

                return '';
            },
        }"
        x-on:close-edit-therapist-modal.window="closeEditTherapistModalFromServer()"
        x-on:close-plan-subscription-modal.window="closePlanSubscriptionModal(); syncSubscriptionSummaryFromWire()"
        x-on:close-manual-days-subscription-modal.window="closeManualDaysModal(); syncSubscriptionSummaryFromWire()"
        x-on:close-referral-gift-modal.window="closeReferralGiftModal(); syncSubscriptionSummaryFromWire()"
        x-on:therapist-subscriptions-changed.window="syncSubscriptionSummaryFromWire()"
        x-on:close-quota-limit-modal.window="closeQuotaLimitModal()"
        x-on:close-remove-quota-limit-modal.window="removeQuotaLimitModalOpen = false; removeQuotaLimitSubmitting = false; pendingRemoveQuotaLimitLabel = ''"
        x-on:open-remove-quota-limit-modal.window="openRemoveQuotaLimitModal($event.detail)"
        x-effect="document.body.style.overflow = (editModalOpen || adjustQuotaModalOpen || planSubscriptionModalOpen || manualDaysModalOpen || referralGiftModalOpen || quotaLimitModalOpen || removeQuotaLimitModalOpen || exportModalOpen) ? 'hidden' : ''"
    >
            <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

            <x-ui.admin-page-header
                :title="$therapistName"
                :subtitle="$therapistEmail"
            >
                <x-slot:leading>
                    <div class="therapist-details__avatar" aria-hidden="true">
                        {{ $therapistAvatarInitials }}
                    </div>
                </x-slot:leading>

                <x-slot:meta>
                    <span
                        class="admin-dashboard__badge"
                        x-bind:class="accountActive ? 'admin-dashboard__badge--success' : 'admin-dashboard__badge--danger'"
                        x-text="accountStatusLabel"
                        title="Account status"
                    ></span>
                    @if ($subscriptionPlan !== '' && $subscriptionStatus !== '')
                        <span
                            class="admin-dashboard__badge admin-dashboard__badge--{{ $subscriptionVariant }}"
                            title="Subscription"
                        >
                            {{ $subscriptionPlan }} · {{ $subscriptionStatus }}
                        </span>
                    @endif
                </x-slot:meta>

                <x-slot:actions>
                    <div class="therapist-details__quick-actions" aria-label="Quick actions">
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                            x-on:click="editModalOpen = true"
                        >
                            <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Edit therapist</span>
                        </button>

                        @if ($canResendActivationLink)
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit"
                                x-on:click="livewire().resendActivationLink()"
                                wire:loading.attr="disabled"
                                wire:target="resendActivationLink"
                            >
                                <x-physio.icon name="send" class="pcd-icon pcd-icon--sm" wire:loading.remove wire:target="resendActivationLink" aria-hidden="true" />
                                <span class="pcd-btn__label">
                                    <x-loading.busy-button wire-target="resendActivationLink" idle-label="Resend activation link" busy-label="Sending…" />
                                </span>
                            </button>
                        @endif

                        @php
                            $exportInProgress = in_array($exportStatus, ['pending', 'generating'], true);
                            $exportGenerating = $exportStatus === 'generating';
                            $exportPending = $exportStatus === 'pending';
                            $exportEtaMinutes = $exportEtaSeconds !== null ? max(1, (int) ceil($exportEtaSeconds / 60)) : null;
                        @endphp
                        <div
                            class="therapist-details__export-action"
                            wire:key="therapist-export-action"
                            @if($exportInProgress) wire:poll.3s.keep-alive="refreshExportStatus" @endif
                        >
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary"
                                x-on:click="exportModalOpen = true"
                                @disabled($exportInProgress)
                            >
                                <x-physio.icon name="download" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">
                                    @if ($exportInProgress)
                                        Export in progress…
                                    @else
                                        Export data
                                    @endif
                                </span>
                            </button>

                            @if ($exportPending)
                                <div class="therapist-details__export-progress" aria-label="Export progress">
                                    <span class="therapist-details__export-progress-label">
                                        Queued — waiting to start…
                                    </span>
                                    <div class="therapist-details__export-progress-track">
                                        <div class="therapist-details__export-progress-fill therapist-details__export-progress-fill--indeterminate"></div>
                                    </div>
                                </div>
                            @elseif ($exportGenerating)
                                <div class="therapist-details__export-progress" aria-label="Export progress">
                                    <span class="therapist-details__export-progress-label">
                                        <strong class="therapist-details__export-progress-percent">{{ $exportProgressPercent ?? 0 }}%</strong>
                                        @if ($exportCurrentStep)
                                            — {{ $exportCurrentStep }}
                                        @endif
                                        @if ($exportPatientsProcessed !== null && $exportTotalPatients)
                                            ({{ $exportPatientsProcessed }} of {{ $exportTotalPatients }} patients done)
                                        @endif
                                        @if ($exportEtaMinutes !== null)
                                            — ~{{ $exportEtaMinutes }} min remaining
                                        @else
                                            — Estimating…
                                        @endif
                                    </span>
                                    <div class="therapist-details__export-progress-track">
                                        <div
                                            class="therapist-details__export-progress-fill therapist-details__export-progress-fill--active"
                                            style="width: {{ $exportProgressPercent ?? 0 }}%;"
                                        ></div>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="therapist-details__account-toggle">
                            <span class="therapist-details__account-toggle-label">Active</span>
                            <x-therapist-active-toggle
                                reactive-state
                                :is-active="$isActive"
                                x-on:click="toggleAccountActive()"
                                x-bind:class="{ 'is-on': accountActive }"
                                x-bind:aria-checked="accountActive ? 'true' : 'false'"
                                x-bind:aria-label="accountActive ? 'Deactivate account' : 'Activate account'"
                                wire-target="setTherapistActive"
                            />
                        </div>
                    </div>
                </x-slot:actions>
            </x-ui.admin-page-header>

            <section class="therapist-details__overview" aria-label="Overview cards">
                <article class="therapist-details__overview-card">
                    <p class="therapist-details__overview-label">Total patients</p>
                    <p class="therapist-details__overview-value">{{ $totalPatients }}</p>
                </article>

                <article class="therapist-details__overview-card">
                    <p class="therapist-details__overview-label">Current plan</p>
                    <p class="therapist-details__overview-value" x-text="subscriptionSummary.plan || '—'"></p>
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
                            <p class="therapist-details__kv-label">Phone number</p>
                            <p class="therapist-details__kv-value">{{ app(\App\Domains\Patients\Support\PhoneDisplayFormatter::class)->format($phone, '—') }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Registration date</p>
                            <p class="therapist-details__kv-value">{{ $registrationDate !== '' ? $registrationDate : '—' }}</p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Last login</p>
                            <p class="therapist-details__kv-value">{{ $lastLoginAt }}</p>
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
                            <p class="therapist-details__kv-value" x-text="subscriptionSummary.plan || '—'"></p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Renewal date</p>
                            <p class="therapist-details__kv-value" x-text="subscriptionSummary.renewalDate || '—'"></p>
                        </div>

                        <div class="therapist-details__kv">
                            <p class="therapist-details__kv-label">Status</p>
                            <p class="therapist-details__kv-value">
                                <template x-if="subscriptionSummary.status !== ''">
                                    <span
                                        class="admin-dashboard__badge"
                                        x-bind:class="`admin-dashboard__badge--${subscriptionStatusVariant()}`"
                                        x-text="subscriptionSummary.status"
                                    ></span>
                                </template>
                                <template x-if="subscriptionSummary.status === ''">
                                    <span>—</span>
                                </template>
                            </p>
                        </div>
                    </div>

                    <article
                        class="therapist-details__sub-end therapist-details__sub-end--in-card"
                        x-bind:class="`therapist-details__sub-end--${subscriptionSummary.endsState}`"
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
                            <template x-if="subscriptionSummary.endsState === 'none'">
                                <div>
                                    <p class="therapist-details__sub-end-value">No active subscription</p>
                                    <p class="therapist-details__sub-end-sub">Assign a plan or add days to start the subscription window.</p>
                                </div>
                            </template>
                            <template x-if="subscriptionSummary.endsState !== 'none'">
                                <div>
                                    <p class="therapist-details__sub-end-value" x-text="subscriptionSummary.endsAt"></p>
                                    <p class="therapist-details__sub-end-sub" x-text="subscriptionEndsSubtext()"></p>
                                </div>
                            </template>
                        </div>
                        <span
                            class="therapist-details__sub-end-badge"
                            x-show="subscriptionSummary.endsState !== 'none'"
                            x-cloak
                            x-text="subscriptionEndsBadgeLabel()"
                        ></span>
                    </article>
                </article>
            </section>

            <article
                class="therapist-details__section-card therapist-details__section-card--whatsapp"
                aria-label="Patient-facing WhatsApp usage"
            >
                <div class="therapist-details__whatsapp-head">
                    <div>
                        <h2 class="therapist-details__section-title">WhatsApp usage</h2>
                        <p class="therapist-details__whatsapp-subtitle">Patient-facing activation links and appointment reminders sent on behalf of this therapist.</p>
                    </div>
                    <p class="therapist-details__whatsapp-period" aria-live="polite">{{ $whatsappUsage['periodLabel'] ?? 'This month' }}</p>
                </div>

                <div
                    class="therapist-details__whatsapp-preference"
                    aria-label="Appointment reminder preference"
                >
                    <p class="therapist-details__whatsapp-preference-label">Reminder timing</p>
                    <div class="therapist-details__whatsapp-preference-body">
                        <p class="therapist-details__whatsapp-preference-mode">{{ $this->reminderModeLabel }}</p>
                        @if ($this->reminderMode === 'fixed_time')
                            <p class="therapist-details__whatsapp-preference-time">
                                <span class="therapist-details__whatsapp-preference-time-label">Daily send time</span>
                                <span class="therapist-details__whatsapp-preference-time-value">{{ $this->reminderTimeLabel !== '' ? $this->reminderTimeLabel : '—' }}</span>
                            </p>
                        @endif
                    </div>
                </div>

                <div class="therapist-details__whatsapp-toolbar" aria-label="WhatsApp usage period filters">
                    <div class="therapist-details__whatsapp-toolbar-main">
                        <div class="therapist-details__whatsapp-filter-group">
                            <span class="therapist-details__whatsapp-filter-label" id="therapist-whatsapp-period-label">Period</span>
                            <div class="therapist-details__whatsapp-period-pills" role="group" aria-labelledby="therapist-whatsapp-period-label">
                                @foreach (['daily' => 'Day', 'weekly' => 'Week', 'monthly' => 'Month', 'yearly' => 'Year'] as $value => $label)
                                    <button
                                        type="button"
                                        @class([
                                            'therapist-details__whatsapp-pill',
                                            'therapist-details__whatsapp-pill--active' => $whatsappPeriod === $value && blank($whatsappDateFrom) && blank($whatsappDateTo),
                                        ])
                                        wire:click="setWhatsAppPeriod(@js($value))"
                                        wire:loading.attr="disabled"
                                        wire:target="setWhatsAppPeriod, applyWhatsAppDateRange, clearWhatsAppDateRange"
                                    >{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>

                        <div class="therapist-details__whatsapp-filter-group">
                            <label class="therapist-details__whatsapp-filter-label" for="therapist-whatsapp-date-from">Custom date range</label>
                            <div class="therapist-details__whatsapp-date-range">
                                <input
                                    type="date"
                                    id="therapist-whatsapp-date-from"
                                    wire:model.live="whatsappDateFrom"
                                    aria-label="From date"
                                >
                                <span class="therapist-details__whatsapp-date-separator" aria-hidden="true">to</span>
                                <input
                                    type="date"
                                    id="therapist-whatsapp-date-to"
                                    wire:model.live="whatsappDateTo"
                                    aria-label="To date"
                                >
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                    wire:click="applyWhatsAppDateRange"
                                    @disabled(! $this->canApplyWhatsAppCustomDateRange())
                                    wire:loading.attr="disabled"
                                    wire:target="applyWhatsAppDateRange"
                                >
                                    <span class="pcd-btn__label">Apply</span>
                                </button>
                                @if (! blank($whatsappDateFrom) && ! blank($whatsappDateTo))
                                    <button
                                        type="button"
                                        class="pcd-btn pcd-btn--ghost pcd-btn--section-edit"
                                        wire:click="clearWhatsAppDateRange"
                                        aria-label="Clear date range"
                                    >
                                        <span class="pcd-btn__label">Clear</span>
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    class="therapist-details__whatsapp-stats"
                    wire:loading.class="therapist-details__whatsapp-stats--loading"
                    wire:target="setWhatsAppPeriod, applyWhatsAppDateRange, clearWhatsAppDateRange"
                >
                    <div class="therapist-details__whatsapp-stat therapist-details__whatsapp-stat--total">
                        <p class="therapist-details__whatsapp-stat-label">Total sends</p>
                        <p class="therapist-details__whatsapp-stat-value">{{ number_format($whatsappUsage['total'] ?? 0) }}</p>
                    </div>
                    <div class="therapist-details__whatsapp-stat">
                        <p class="therapist-details__whatsapp-stat-label">Activation links</p>
                        <p class="therapist-details__whatsapp-stat-value">{{ number_format($whatsappUsage['activation'] ?? 0) }}</p>
                    </div>
                    <div class="therapist-details__whatsapp-stat">
                        <p class="therapist-details__whatsapp-stat-label">Appointment reminders</p>
                        <p class="therapist-details__whatsapp-stat-value">{{ number_format($whatsappUsage['reminders'] ?? 0) }}</p>
                    </div>
                </div>
            </article>

            <div wire:key="therapist-storage-{{ $storageStatsVersion }}"
                 style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px;
                        padding:24px; margin-top:24px;">

                <div class="tsd-section-header"
                     style="display:flex; align-items:center; justify-content:space-between;
                            margin-bottom:20px;">
                    <h3 class="therapist-details__section-title" style="margin:0;">Storage</h3>
                    @if ($adjustStorageQuotaEnabled)
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                            x-on:click="openAdjustStorageQuotaModal()"
                        >
                            <span class="pcd-btn__label">Adjust quota</span>
                        </button>
                    @else
                        <div style="display:flex; flex-direction:column; align-items:flex-end; gap:4px;">
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                                disabled
                                aria-disabled="true"
                            >
                                <span class="pcd-btn__label">Adjust quota</span>
                            </button>
                            <span style="font-size:11px; color:#9ca3af;">Available in a later phase</span>
                        </div>
                    @endif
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

    {{-- Edit Therapist Modal --}}
    @include('filament.admin.TherapistPage.EditTherapist')

    @if ($adjustStorageQuotaEnabled)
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
    @endif

    @include('filament.admin.TherapistPage.partials.add-plan-subscription-modal')
    @include('filament.admin.TherapistPage.partials.add-manual-days-subscription-modal')
    @include('filament.admin.TherapistPage.partials.send-referral-gift-modal')
    @include('filament.admin.TherapistPage.partials.add-quota-limit-modal')
    @include('filament.admin.TherapistPage.partials.remove-quota-limit-confirm')
    @include('filament.admin.TherapistPage.partials.export-therapist-confirm')

    @php
        $planSubscriptionJsPath = public_path('js/filament/Therapist/therapist-plan-subscription-form.js');
        $planSubscriptionJsVer = is_file($planSubscriptionJsPath) ? (string) filemtime($planSubscriptionJsPath) : (string) time();
    @endphp
    <script src="{{ asset('js/filament/Therapist/therapist-plan-subscription-form.js') }}?v={{ $planSubscriptionJsVer }}"></script>
</x-filament::page>
