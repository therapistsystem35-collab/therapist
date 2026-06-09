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

    $storageQuotaLabel = $storageStats['quota_mb'] >= 1024
        ? round($storageStats['quota_mb'] / 1024, 1).' GB'
        : $storageStats['quota_mb'].' MB';

    $storagePresets = [
        1024 => '1 GB',
        2048 => '2 GB',
        5120 => '5 GB',
        10240 => '10 GB',
        20480 => '20 GB',
    ];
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

    .tsd-quota-input {
        width: 100%; padding: 8px 12px; border: 1px solid #d1d5db;
        border-radius: 8px; font-size: 14px; outline: none; box-sizing: border-box;
    }
    .tsd-quota-input:focus {
        border-color: #1a7abf; box-shadow: 0 0 0 3px rgba(26,122,191,0.12);
    }

    @media (max-width: 640px) {
        .tsd-stats-row    { flex-direction: column; gap: 12px; }
        .tsd-section-header { flex-direction: column; align-items: flex-start; gap: 10px; }
    }
</style>

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/therapist-details.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">
    <div
        x-data="{
            editModalOpen: false,
            editSubmitting: false,
            submitEditTherapist(formEl) {
                if (this.editSubmitting) return;
                if (!formEl || !formEl.reportValidity()) return;
                this.editSubmitting = true;
                $wire.updateTherapistData().finally(() => { this.editSubmitting = false; });
            },
            closeEditTherapistModal() {
                if (this.editSubmitting) return;
                this.editModalOpen = false;
                $wire.resetEditForm();
            },
            closeEditTherapistModalFromServer() {
                this.editModalOpen = false;
            },
        }"
        x-on:close-edit-therapist-modal.window="closeEditTherapistModalFromServer()"
        x-effect="document.body.style.overflow = editModalOpen ? 'hidden' : ''"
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

                        <div class="therapist-details__account-toggle">
                            <span class="therapist-details__account-toggle-label">Account active</span>
                            <x-therapist-active-toggle
                                :is-active="$this->isActive"
                                wire:click="toggleTherapistActive"
                                wire-target="toggleTherapistActive"
                            />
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
                    </div>
                </article>

                <article class="therapist-details__section-card">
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
                </article>
            </section>

            <div style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px;
                        padding:24px; margin-top:24px;">

                <div class="tsd-section-header"
                     style="display:flex; align-items:center; justify-content:space-between;
                            margin-bottom:20px;">
                    <h3 class="therapist-details__section-title" style="margin:0;">Storage</h3>
                    <button
                        type="button"
                        wire:click="openAdjustQuotaModal"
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
                            <span style="font-size:13px; color:#374151; font-weight:500;">
                                {{ $storageStats['used_label'] }}
                            </span>
                            <span style="font-size:13px; font-weight:700; color:#111827;">
                                {{ $storageStats['used_percent'] }}%
                            </span>
                        </div>
                        <div class="tsd-bar-track">
                            <div class="tsd-bar-fill {{ $storageStats['status'] }}"
                                 style="width: {{ $storageStats['used_percent'] }}%;">
                            </div>
                        </div>
                    </div>
                    <div style="flex-shrink:0;">
                        <span class="tsd-badge {{ $storageStats['status'] }}">
                            {{ strtoupper($storageStats['status']) }}
                        </span>
                    </div>
                </div>

                <div class="tsd-stats-row"
                     style="display:flex; gap:32px; margin-top:20px; padding-top:16px;
                            border-top:1px solid #f3f4f6;">
                    <div>
                        <p class="tsd-stat-label">Quota</p>
                        <p class="tsd-stat-value">{{ $storageQuotaLabel }}</p>
                    </div>
                    <div>
                        <p class="tsd-stat-label">Files</p>
                        <p class="tsd-stat-value">{{ number_format($storageStats['file_count']) }}</p>
                    </div>
                    <div>
                        <p class="tsd-stat-label">Remaining</p>
                        <p class="tsd-stat-value">{{ $storageStats['remaining_label'] }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Edit Therapist Modal --}}
    @include('filament.admin.TherapistPage.EditTherapist')

    {{-- Adjust Storage Quota Modal --}}
    <template x-teleport="body">
        <div
            x-show="$wire.showAdjustQuotaModal"
            x-transition.opacity
            x-cloak
            style="position:fixed; inset:0; z-index:9999; display:flex;
                   align-items:center; justify-content:center;
                   background:rgba(0,0,0,0.45);"
            x-on:keydown.escape.window="$wire.closeAdjustQuotaModal()"
        >
            <div
                style="position:relative; width:100%; max-width:420px;
                        background:#ffffff; border-radius:12px; padding:28px;
                        z-index:10000; margin:16px;"
                x-on:click.outside="$wire.closeAdjustQuotaModal()"
            >
                <h3 style="font-size:16px; font-weight:700; color:#111827;
                           margin:0 0 6px;">
                    Adjust Storage Quota
                </h3>
                <p style="font-size:13px; color:#6b7280; margin:0 0 20px;">
                    Current quota:
                    <strong>{{ $storageQuotaLabel }}</strong>.
                    Enter a new quota in MB.
                </p>

                <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
                    @foreach ($storagePresets as $presetMb => $presetLabel)
                        <button
                            type="button"
                            wire:click="$set('adjustQuotaInput', '{{ $presetMb }}')"
                            style="font-size:12px; padding:4px 12px; border-radius:6px;
                                   cursor:pointer; font-weight:500;
                                   border: 1px solid {{ $storageStats['quota_mb'] == $presetMb ? '#1a7abf' : '#e5e7eb' }};
                                   background: {{ $storageStats['quota_mb'] == $presetMb ? '#eff6ff' : '#f9fafb' }};
                                   color: {{ $storageStats['quota_mb'] == $presetMb ? '#1a7abf' : '#374151' }};">
                            {{ $presetLabel }}
                        </button>
                    @endforeach
                </div>

                <div style="margin-bottom:16px;">
                    <label style="font-size:12px; font-weight:600; color:#374151;
                                  display:block; margin-bottom:6px;">
                        Custom value (MB)
                    </label>
                    <input
                        type="number"
                        wire:model="adjustQuotaInput"
                        min="1024"
                        max="102400"
                        step="1024"
                        class="tsd-quota-input"
                        placeholder="e.g. 5120"
                    />
                    @if ($adjustQuotaError !== '')
                        <p style="font-size:12px; color:#dc2626; margin:6px 0 0;">
                            {{ $adjustQuotaError }}
                        </p>
                    @endif
                </div>

                <div style="display:flex; gap:10px; justify-content:flex-end;">
                    <button
                        type="button"
                        wire:click="closeAdjustQuotaModal"
                        style="font-size:13px; padding:8px 18px; border-radius:8px;
                               border:1px solid #e5e7eb; background:#ffffff;
                               color:#374151; cursor:pointer;">
                        Cancel
                    </button>
                    <button
                        type="button"
                        wire:click="saveStorageQuota"
                        wire:loading.attr="disabled"
                        wire:target="saveStorageQuota"
                        style="font-size:13px; padding:8px 18px; border-radius:8px;
                               border:none; background:#1a7abf; color:#ffffff;
                               font-weight:600; cursor:pointer;">
                        <span wire:loading.remove wire:target="saveStorageQuota">Save quota</span>
                        <span wire:loading wire:target="saveStorageQuota">Saving...</span>
                    </button>
                </div>
            </div>
        </div>
    </template>
    </div>
</x-filament::page>
