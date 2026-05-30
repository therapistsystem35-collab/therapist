@php
    $statusKey = strtolower((string) ($patient['status'] ?? ''));
    $statusVariant = match ($statusKey) {
        'active' => 'success',
        'disabled' => 'neutral',
        default => 'neutral',
    };
    $statusLabel = $patient['status'] ?? '—';

    // Cache-bust each CSS file on every save so the browser can't keep
    // an old version once we rewrite a stylesheet — that's what produced
    // the broken-layout flash on the Patients list page.
    $patientDetailCssVer = @filemtime(public_path('css/filament/Admin/Pages/patient-detail.css')) ?: time();
    $adminDashCssVer = @filemtime(public_path('css/filament/Admin/Pages/admin-dashboard.css')) ?: time();
    $formModalCssVer = @filemtime(public_path('css/filament/form-modal.css')) ?: time();
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}?v={{ $adminDashCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/patient-detail.css') }}?v={{ $patientDetailCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}?v={{ $formModalCssVer }}" rel="stylesheet">

    <div
        x-data="{
            disableModalOpen: @entangle('showDisableModal'),
            disableSubmitting: false,
            enableSubmitting: false,
            openDisableModal() { this.disableModalOpen = true; },
            closeDisableModal() {
                if (this.disableSubmitting) return;
                this.disableModalOpen = false;
            },
            confirmDisable() {
                if (this.disableSubmitting) return;
                this.disableSubmitting = true;
                $wire.disableAccount().finally(() => { this.disableSubmitting = false; });
            },
            triggerEnable() {
                if (this.enableSubmitting) return;
                this.enableSubmitting = true;
                $wire.enableAccount().finally(() => { this.enableSubmitting = false; });
            },
        }"
        x-on:close-disable-patient-modal.window="disableModalOpen = false; disableSubmitting = false;"
        x-effect="document.body.style.overflow = disableModalOpen ? 'hidden' : ''"
    >
        <div class="admin-page-shell">
            <div class="admin-page-shell__card patient-detail">

                {{-- ─── Back link ─────────────────────────────────────── --}}
                <a
                    href="{{ \App\Filament\Admin\Pages\Patients::getUrl(panel: 'admin') }}"
                    class="patient-detail__back"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="m15 18-6-6 6-6"/>
                    </svg>
                    Back to patients
                </a>

                <div class="patient-detail__layout detail-layout">
                    {{-- ─── LEFT COLUMN ─────────────────────────────────── --}}
                    <div class="patient-detail__left">

                        {{-- Header card --}}
                        <article class="patient-detail__card patient-detail__header-card">
                            <div class="patient-detail__header-row">
                                <span class="patient-detail__avatar" aria-hidden="true">
                                    {{ $patient['initials'] ?? '—' }}
                                </span>
                                <div class="patient-detail__header-meta">
                                    <div class="patient-detail__header-title-row">
                                        <h1 class="patient-detail__title">
                                            {{ $patient['name'] ?? '—' }}
                                        </h1>
                                        <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                                            {{ $statusLabel }}
                                        </span>
                                    </div>
                                    <p class="patient-detail__subtitle">
                                        {{ $patient['file_no'] ?? '—' }}
                                        @if (! empty($patient['discipline']))
                                            <span class="patient-detail__divider" aria-hidden="true">·</span>
                                            {{ $patient['discipline'] }}
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <div class="patient-detail__header-actions">
                                @if (! empty($patient['is_active']))
                                    <button
                                        type="button"
                                        class="patient-detail__btn patient-detail__btn--danger"
                                        x-on:click="openDisableModal()"
                                        x-bind:disabled="disableSubmitting"
                                    >
                                        <span x-show="! disableSubmitting">Disable account</span>
                                        <span x-show="disableSubmitting" x-cloak>Disabling…</span>
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        class="patient-detail__btn patient-detail__btn--secondary"
                                        x-on:click="triggerEnable()"
                                        x-bind:disabled="enableSubmitting"
                                    >
                                        <span x-show="! enableSubmitting">Enable account</span>
                                        <span x-show="enableSubmitting" x-cloak>Enabling…</span>
                                    </button>
                                @endif
                                @if (! empty($therapist['encrypted_id']))
                                    <a
                                        href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => $therapist['encrypted_id']]) }}"
                                        target="_blank"
                                        rel="noopener"
                                        class="patient-detail__btn patient-detail__btn--secondary"
                                    >
                                        View in therapist panel
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 3h7v7"/>
                                            <path d="M10 14 21 3"/>
                                            <path d="M21 14v7H3V3h7"/>
                                        </svg>
                                    </a>
                                @endif
                            </div>
                        </article>

                        {{-- Identity & contact --}}
                        <article class="patient-detail__card">
                            <header class="patient-detail__card-head">
                                <h2 class="patient-detail__card-title">Identity &amp; contact</h2>
                                <p class="patient-detail__card-hint">Read-only — admin cannot edit clinical data.</p>
                            </header>
                            <dl class="patient-detail__kv-grid">
                                <div class="patient-detail__kv">
                                    <dt class="patient-detail__kv-label">Full name</dt>
                                    <dd class="patient-detail__kv-value">{{ $patient['name'] ?? '—' }}</dd>
                                </div>
                                <div class="patient-detail__kv">
                                    <dt class="patient-detail__kv-label">Date of birth</dt>
                                    <dd class="patient-detail__kv-value">{{ $patient['date_of_birth'] ?? '—' }}</dd>
                                </div>
                                <div class="patient-detail__kv">
                                    <dt class="patient-detail__kv-label">Age</dt>
                                    <dd class="patient-detail__kv-value">
                                        @if ($patient['age'] !== null)
                                            {{ $patient['age'] }} years
                                        @else
                                            —
                                        @endif
                                    </dd>
                                </div>
                                <div class="patient-detail__kv">
                                    <dt class="patient-detail__kv-label">Gender</dt>
                                    <dd class="patient-detail__kv-value">{{ $patient['gender'] ?? '—' }}</dd>
                                </div>
                                <div class="patient-detail__kv">
                                    <dt class="patient-detail__kv-label">Phone</dt>
                                    <dd class="patient-detail__kv-value">{{ $patient['phone'] ?? '—' }}</dd>
                                </div>
                                <div class="patient-detail__kv">
                                    <dt class="patient-detail__kv-label">Email</dt>
                                    <dd class="patient-detail__kv-value">{{ $patient['email'] ?? '—' }}</dd>
                                </div>
                                <div class="patient-detail__kv">
                                    <dt class="patient-detail__kv-label">Nationality</dt>
                                    <dd class="patient-detail__kv-value">{{ $patient['nationality'] ?? '—' }}</dd>
                                </div>
                            </dl>
                        </article>

                        {{-- Assigned therapist --}}
                        <article class="patient-detail__card">
                            <header class="patient-detail__card-head">
                                <h2 class="patient-detail__card-title">Assigned therapist</h2>
                            </header>

                            @if (! empty($therapist['name']))
                                <div class="patient-detail__therapist">
                                    <span class="patient-detail__therapist-avatar" aria-hidden="true">
                                        {{ strtoupper(substr($therapist['name'] ?? '?', 0, 1)) }}
                                    </span>
                                    <div class="patient-detail__therapist-meta">
                                        <div class="patient-detail__therapist-row">
                                            <p class="patient-detail__therapist-name">
                                                {{ $therapist['name'] }}
                                            </p>
                                            @if (! empty($therapist['encrypted_id']))
                                                <a
                                                    href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => $therapist['encrypted_id']]) }}"
                                                    class="patient-detail__link"
                                                >
                                                    View therapist →
                                                </a>
                                            @endif
                                        </div>
                                        <p class="patient-detail__therapist-sub">
                                            {{ $therapist['discipline'] ?? '—' }}
                                            @if (! empty($therapist['plan']))
                                                <span class="patient-detail__divider" aria-hidden="true">·</span>
                                                {{ $therapist['plan'] }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <dl class="patient-detail__therapist-kv">
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">File no in this therapist</dt>
                                        <dd class="patient-detail__kv-value">{{ $therapist['file_no'] ?? '—' }}</dd>
                                    </div>
                                    <div class="patient-detail__kv">
                                        <dt class="patient-detail__kv-label">First visit date</dt>
                                        <dd class="patient-detail__kv-value">{{ $therapist['first_visit_date'] ?? '—' }}</dd>
                                    </div>
                                </dl>
                            @else
                                <div class="patient-detail__empty">
                                    <p class="patient-detail__empty-title">No therapist assigned yet.</p>
                                    <p class="patient-detail__empty-text">
                                        Once the patient is linked to a therapist, the assignment will appear here.
                                    </p>
                                </div>
                            @endif
                        </article>
                    </div>

                    {{-- ─── RIGHT COLUMN ────────────────────────────────── --}}
                    <div class="patient-detail__right">
                        <article class="patient-detail__card">
                            <header class="patient-detail__card-head">
                                <h2 class="patient-detail__card-title">Account</h2>
                            </header>

                            <dl class="patient-detail__kv-stack">
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Status</dt>
                                    <dd class="patient-detail__kv-value">
                                        @if (! empty($account['status']))
                                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                                                {{ $account['status'] }}
                                            </span>
                                        @else
                                            <span class="patient-detail__muted">—</span>
                                        @endif
                                    </dd>
                                </div>
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Account type</dt>
                                    <dd class="patient-detail__kv-value">{{ $account['account_type'] }}</dd>
                                </div>
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Portal access</dt>
                                    <dd class="patient-detail__kv-value">
                                        {{ $account['portal_access'] }}
                                        <span class="patient-detail__chip">Phase 2</span>
                                    </dd>
                                </div>
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Created by</dt>
                                    <dd class="patient-detail__kv-value">{{ $account['created_by'] ?? '—' }}</dd>
                                </div>
                                <div class="patient-detail__kv-row">
                                    <dt class="patient-detail__kv-label">Created on</dt>
                                    <dd class="patient-detail__kv-value">{{ $account['created_on'] ?? '—' }}</dd>
                                </div>
                            </dl>

                            <div class="patient-detail__account-actions">
                                @if (! empty($patient['is_active']))
                                    <button
                                        type="button"
                                        class="patient-detail__btn patient-detail__btn--danger patient-detail__btn--block"
                                        x-on:click="openDisableModal()"
                                        x-bind:disabled="disableSubmitting"
                                    >
                                        <span x-show="! disableSubmitting">Disable account</span>
                                        <span x-show="disableSubmitting" x-cloak>Disabling…</span>
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        class="patient-detail__btn patient-detail__btn--secondary patient-detail__btn--block"
                                        x-on:click="triggerEnable()"
                                        x-bind:disabled="enableSubmitting"
                                    >
                                        <span x-show="! enableSubmitting">Enable account</span>
                                        <span x-show="enableSubmitting" x-cloak>Enabling…</span>
                                    </button>
                                @endif
                                <button
                                    type="button"
                                    class="patient-detail__btn patient-detail__btn--ghost patient-detail__btn--block"
                                    disabled
                                    title="Available once the patient portal ships in Phase 2"
                                >
                                    Reset portal access
                                </button>
                            </div>
                        </article>
                    </div>
                </div>
            </div>
        </div>

        {{-- ─── Disable account confirmation modal ──────────────────── --}}
        {{-- Always-in-DOM. Alpine drives `.is-open` and `.tm-overlay`
             CSS handles display:none / display:flex (no x-show needed —
             mirrors components/confirm-modal.blade.php). Teleport keeps
             it centered above Filament's chrome. wire:confirm is forbidden
             — see theralink-form-modal-pattern. --}}
        <template x-teleport="body">
            <div
                class="tm-overlay"
                role="dialog"
                aria-modal="true"
                aria-labelledby="disable-patient-modal-title"
                x-bind:class="{ 'is-open': disableModalOpen }"
                x-on:click.self="closeDisableModal()"
                x-on:keydown.escape.window="disableModalOpen && closeDisableModal()"
                x-cloak
            >
                <div class="tm-modal tm-modal--confirm" x-on:click.stop>
                    <div class="tm-modal__header">
                        <div>
                            <h2 id="disable-patient-modal-title" class="tm-modal__title">
                                Disable account
                            </h2>
                            <p class="tm-modal__subtitle">
                                This change can be reverted by an admin.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="tm-modal__close"
                            x-on:click="closeDisableModal()"
                            x-bind:disabled="disableSubmitting"
                            aria-label="Close"
                        >
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="tm-confirm-body">
                        <p class="tm-confirm-text">
                            Disabling this account will prevent
                            <strong class="tm-confirm-name">{{ $patient['name'] ?? 'this patient' }}</strong>
                            from accessing the patient portal (Phase 2).
                        </p>
                        <p class="tm-confirm-hint">
                            The therapist&rsquo;s records and sessions are not affected.
                        </p>
                    </div>

                    <div class="tm-footer tm-footer--confirm">
                        <button
                            type="button"
                            class="tm-btn tm-btn--cancel"
                            x-bind:disabled="disableSubmitting"
                            x-on:click="closeDisableModal()"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            class="tm-btn tm-btn--danger"
                            x-bind:disabled="disableSubmitting"
                            x-on:click="confirmDisable()"
                        >
                            <span x-show="! disableSubmitting">Disable account</span>
                            <span x-show="disableSubmitting" x-cloak>Disabling…</span>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>
</x-filament::page>
