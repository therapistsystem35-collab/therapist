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
            /**
             * Profile tab owns edit / activate / resend. Header Alpine opens the Pattern A
             * modal and forwards mutations to the nested Livewire island.
             */
            therapistProfileWire() {
                const el = document.querySelector('[data-admin-therapist-profile-tab]');
                if (el && typeof Livewire !== 'undefined') {
                    const root = el.hasAttribute('wire:id') ? el : el.closest('[wire\\:id]');
                    if (root) {
                        const component = Livewire.find(root.getAttribute('wire:id'));
                        if (component) {
                            return component;
                        }
                    }
                }

                return null;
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

                const profileWire = this.therapistProfileWire();
                if (!profileWire || !this.therapistId) {
                    return;
                }

                const nextActive = !this.accountActive;
                this.accountActive = nextActive;
                this.accountStatusLabel = nextActive ? 'Active' : 'Suspended';
                this.accountToggleSubmitting = true;

                profileWire.setTherapistActive(this.therapistId, nextActive)
                    .then(() => this.syncAccountStatusFromWire())
                    .catch(() => {
                        this.accountActive = !nextActive;
                        this.accountStatusLabel = this.accountActive ? 'Active' : 'Suspended';
                    })
                    .finally(() => {
                        this.accountToggleSubmitting = false;
                    });
            },
            editModalOpen: false,
            editSubmitting: false,
            exportModalOpen: false,
            exportSubmitting: false,
            openEditTherapistModal() {
                this.editModalOpen = true;
                if (typeof Livewire !== 'undefined') {
                    Livewire.dispatch('open-admin-edit-therapist');
                }
            },
            submitEditTherapist(formEl) {
                if (this.editSubmitting) return;
                if (!formEl || !formEl.reportValidity()) return;
                const profileWire = this.therapistProfileWire();
                if (!profileWire) { return; }
                const payload = Object.fromEntries(new FormData(formEl).entries());
                this.editSubmitting = true;
                profileWire.updateTherapistData(payload).finally(() => { this.editSubmitting = false; });
            },
            closeEditTherapistModal() {
                if (this.editSubmitting) return;
                this.editModalOpen = false;
                const profileWire = this.therapistProfileWire();
                if (profileWire) {
                    profileWire.resetEditForm();
                }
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
            goToTab(tab) {
                this.livewire()?.call('loadTab', tab);
            },
        }"
        x-on:close-edit-therapist-modal.window="closeEditTherapistModalFromServer()"
        x-on:therapist-header-synced.window="syncAccountStatusFromWire(); syncSubscriptionSummaryFromWire()"
        x-effect="document.body.style.overflow = (editModalOpen || exportModalOpen) ? 'hidden' : ''"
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
                            x-on:click="openEditTherapistModal()"
                        >
                            <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Edit therapist</span>
                        </button>

                        @if ($canResendActivationLink)
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit"
                                x-on:click="therapistProfileWire()?.resendActivationLink()"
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

            <nav class="therapist-details__tabs" role="tablist" aria-label="Therapist detail sections">
                <button type="button" role="tab" class="therapist-details__tab"
                        x-bind:class="{ 'therapist-details__tab--active': $wire.activeTab === 'profile' }"
                        x-bind:aria-selected="($wire.activeTab === 'profile').toString()"
                        aria-controls="td-panel-profile"
                        id="td-tab-profile"
                        x-on:click="goToTab('profile')">Profile</button>
                <button type="button" role="tab" class="therapist-details__tab"
                        x-bind:class="{ 'therapist-details__tab--active': $wire.activeTab === 'subscription' }"
                        x-bind:aria-selected="($wire.activeTab === 'subscription').toString()"
                        aria-controls="td-panel-subscription"
                        id="td-tab-subscription"
                        x-on:click="goToTab('subscription')">Subscription</button>
                <button type="button" role="tab" class="therapist-details__tab"
                        x-bind:class="{ 'therapist-details__tab--active': $wire.activeTab === 'quota' }"
                        x-bind:aria-selected="($wire.activeTab === 'quota').toString()"
                        aria-controls="td-panel-quota"
                        id="td-tab-quota"
                        x-on:click="goToTab('quota')">Quota</button>
                <button type="button" role="tab" class="therapist-details__tab"
                        x-bind:class="{ 'therapist-details__tab--active': $wire.activeTab === 'activity' }"
                        x-bind:aria-selected="($wire.activeTab === 'activity').toString()"
                        aria-controls="td-panel-activity"
                        id="td-tab-activity"
                        x-on:click="goToTab('activity')">Activity</button>
            </nav>

            {{--
                Profile Livewire stays mounted (edit modal + activate/resend). The whole
                panel collapses off-tab; the edit modal teleports to body so header Edit
                still works from other tabs.
            --}}
            <div
                id="td-panel-profile"
                class="therapist-details__tab-panel"
                role="tabpanel"
                aria-labelledby="td-tab-profile"
                x-bind:class="{ 'therapist-details__tab-panel--inactive': $wire.activeTab !== 'profile' }"
                x-bind:aria-hidden="($wire.activeTab !== 'profile').toString()"
            >
                @livewire(\App\Filament\Admin\Livewire\AdminTherapistProfileTab::class, [
                    'therapistId' => $therapistId,
                ], key('admin-therapist-profile-'.$therapistId))
            </div>

            {{-- Subscription --}}
            <div
                id="td-panel-subscription"
                class="therapist-details__tab-panel"
                role="tabpanel"
                aria-labelledby="td-tab-subscription"
                x-show="$wire.activeTab === 'subscription'"
                x-cloak
            >
                @livewire(\App\Filament\Admin\Livewire\AdminTherapistSubscriptionTab::class, [
                    'therapistId' => $therapistId,
                ], key('admin-therapist-subscription-'.$therapistId))
            </div>

            {{-- Quota (lazy) --}}
            <div
                id="td-panel-quota"
                class="therapist-details__tab-panel"
                role="tabpanel"
                aria-labelledby="td-tab-quota"
                x-show="$wire.activeTab === 'quota'"
                x-cloak
            >
                @if (($loadedTabs['quota'] ?? false) || $activeTab === 'quota')
                    @livewire(\App\Filament\Admin\Livewire\AdminTherapistQuotaLimitsTab::class, [
                        'therapistId' => $therapistId,
                    ], key('admin-therapist-quota-'.$therapistId))
                @endif
            </div>

            {{-- Activity / WhatsApp (lazy) --}}
            <div
                id="td-panel-activity"
                class="therapist-details__tab-panel"
                role="tabpanel"
                aria-labelledby="td-tab-activity"
                x-show="$wire.activeTab === 'activity'"
                x-cloak
            >
                @if (($loadedTabs['activity'] ?? false) || $activeTab === 'activity')
                    @livewire(\App\Filament\Admin\Livewire\AdminTherapistActivityTab::class, [
                        'therapistId' => $therapistId,
                    ], key('admin-therapist-activity-'.$therapistId))
                @endif
            </div>

    @include('filament.admin.TherapistPage.partials.export-therapist-confirm')
    </div>
</x-filament::page>
