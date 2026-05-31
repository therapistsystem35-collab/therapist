@php
    // Cache-bust on every CSS save so a stale browser cache can't render
    // the old class names against the new markup (which is what produced
    // the giant-SVG layout the first time this page was opened).
    $patientsCssVer = @filemtime(public_path('css/filament/Admin/Pages/patients.css')) ?: time();
    $adminDashCssVer = @filemtime(public_path('css/filament/Admin/Pages/admin-dashboard.css')) ?: time();
    $formModalCssVer = @filemtime(public_path('css/filament/form-modal.css')) ?: time();
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}?v={{ $adminDashCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/patients.css') }}?v={{ $patientsCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}?v={{ $formModalCssVer }}" rel="stylesheet">

    <div
        class="admin-page-shell"
        x-data="{
            createModalOpen: false,
            deleteModalOpen: @entangle('showDeleteModal'),
            deleteConfirmText: @entangle('deleteConfirmText'),
            patientSearchSubmitting: false,
            patientCreateSubmitting: false,
            patientStateSubmitting: false,
            forceCreateStateSubmitting: false,
            createPatientDirectlySubmitting: false,
            runWire(flag, callback) {
                return window.tlRunWire(this, flag, callback);
            },
            submitPatientSearch() {
                if (this.patientSearchSubmitting) return;
                this.patientSearchSubmitting = true;
                $wire.searchPatient().finally(() => { this.patientSearchSubmitting = false; });
            },
            submitCreatePatient() {
                if (this.patientCreateSubmitting) return;
                this.patientCreateSubmitting = true;
                $wire.createNewPatient().finally(() => { this.patientCreateSubmitting = false; });
            },
            resetPatientSearchState() {
                if (this.patientStateSubmitting) return;
                this.patientStateSubmitting = true;
                $wire.resetSearchState().finally(() => { this.patientStateSubmitting = false; });
            },
            clearPatientModalBusyState() {
                this.patientSearchSubmitting = false;
                this.patientCreateSubmitting = false;
                this.patientStateSubmitting = false;
                this.forceCreateStateSubmitting = false;
                this.createPatientDirectlySubmitting = false;
            },
            closeDeleteModal() {
                this.deleteModalOpen = false;
                $wire.closeDeleteModal();
            },
        }"
        x-on:close-admin-add-patient-modal.window="createModalOpen = false; clearPatientModalBusyState()"
        x-effect="document.body.style.overflow = (createModalOpen || deleteModalOpen) ? 'hidden' : ''"
    >
        <div class="admin-page-shell__card patients-page">

            <header class="patients-page__header">
                <div class="patients-page__header-text">
                    <h1 class="patients-page__heading">Patients</h1>
                    <p class="patients-page__subheading">Manage patient accounts across the platform.</p>
                </div>
                <button
                    type="button"
                    class="patients-page__primary-btn"
                    x-on:click="createModalOpen = true"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    Add patient
                </button>
            </header>

            {{-- ─── Stat cards ─────────────────────────────────────────── --}}
            <section class="patients-page__stats" aria-label="Patient statistics">
                <article class="patients-page__stat">
                    <div class="patients-page__stat-head">
                        <p class="patients-page__stat-label">Total patients</p>
                        <span class="patients-page__stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                                <circle cx="9" cy="7" r="4"/>
                                <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                                <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                            </svg>
                        </span>
                    </div>
                    <p class="patients-page__stat-value">{{ number_format($stats['total']) }}</p>
                    <p class="patients-page__stat-meta">All patients on the platform</p>
                </article>

                <article class="patients-page__stat">
                    <div class="patients-page__stat-head">
                        <p class="patients-page__stat-label">Active</p>
                        <span class="patients-page__stat-icon patients-page__stat-icon--success" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 6 9 17l-5-5"/>
                            </svg>
                        </span>
                    </div>
                    <p class="patients-page__stat-value">{{ number_format($stats['active']) }}</p>
                    <p class="patients-page__stat-meta">Accounts currently enabled</p>
                </article>

                <article class="patients-page__stat">
                    <div class="patients-page__stat-head">
                        <p class="patients-page__stat-label">Disabled</p>
                        <span class="patients-page__stat-icon patients-page__stat-icon--muted" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>
                            </svg>
                        </span>
                    </div>
                    <p class="patients-page__stat-value">{{ number_format($stats['disabled']) }}</p>
                    <p class="patients-page__stat-meta">Accounts the admin has disabled</p>
                </article>
            </section>

            {{-- ─── Toolbar ────────────────────────────────────────────── --}}
            <section class="patients-page__toolbar" aria-label="Patient filters and search">
                <div class="patients-page__filter">
                    <label class="patients-page__label" for="patient-search">Search</label>
                    <input
                        id="patient-search"
                        type="search"
                        class="patients-page__input"
                        placeholder="Search by name, email or phone..."
                        wire:model.live.debounce.300ms="search"
                    />
                </div>

                {{-- Free-text therapist search; never a <select>. Dropdown does not
                     scale once there are 100+ therapists (PRD requirement). --}}
                <div class="patients-page__filter">
                    <label class="patients-page__label" for="therapist-search">Therapist</label>
                    <input
                        id="therapist-search"
                        type="search"
                        class="patients-page__input"
                        placeholder="Search therapist by name, phone or email..."
                        wire:model.live.debounce.300ms="therapistSearch"
                    />
                </div>

                <div class="patients-page__filter">
                    <label class="patients-page__label" for="patient-status-filter">Account status</label>
                    <select
                        id="patient-status-filter"
                        class="patients-page__select"
                        wire:model.live="statusFilter"
                    >
                        <option value="">All accounts</option>
                        <option value="active">Active</option>
                        <option value="disabled">Disabled</option>
                    </select>
                </div>
            </section>

            {{-- ─── Table (desktop / tablet) ───────────────────────────── --}}
            <section class="patients-page__table-section tl-loading-table-anchor" aria-label="Patients table">
                <x-loading.table-overlay target="search,therapistSearch,statusFilter" />

                <div class="patients-table-wrap">
                    <table class="patients-page__table">
                        <thead>
                            <tr>
                                <th class="patients-page__col-patient">Patient</th>
                                <th class="patients-page__col-therapist">Assigned therapist</th>
                                <th class="patients-page__col-contact col-contact">Contact</th>
                                <th class="patients-page__col-status">Status</th>
                                <th class="patients-page__col-actions" aria-label="Actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($patients as $user)
                                @php
                                    $firstPatient = $user->patients->first();
                                    $detailPatientId = $firstPatient !== null
                                        ? \App\Core\Support\EncryptedId::encode((int) $firstPatient->id)
                                        : null;
                                    $isActive = $user->patients->contains('is_active', true);
                                    $statusVariant = $isActive ? 'success' : 'neutral';
                                    $patientName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
                                    $patientName = $patientName !== '' ? $patientName : '—';
                                    $initials = $user->initials() !== '' ? strtoupper($user->initials()) : '—';
                                    $fileNo = $firstPatient?->file_no ?? '—';
                                @endphp
                                <tr>
                                    <td class="patients-page__col-patient">
                                        <div class="patients-page__name">
                                            <span class="patients-page__avatar" aria-hidden="true">
                                                {{ $initials }}
                                            </span>
                                            <div class="patients-page__name-meta">
                                                <p class="patients-page__name-title">
                                                    @if ($detailPatientId !== null)
                                                        <a
                                                            href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $detailPatientId]) }}"
                                                            class="patients-page__name-link"
                                                        >
                                                            {{ $patientName }}
                                                        </a>
                                                    @else
                                                        {{ $patientName }}
                                                    @endif
                                                </p>
                                                <p class="patients-page__name-sub">{{ $fileNo }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="patients-page__col-therapist">
                                        @php $firstRecord = $user->patients->first(); @endphp
                                        @if ($firstRecord !== null)
                                            @php
                                                $therapist = $firstRecord->therapist;
                                                $therapistUser = $therapist?->user;
                                                $therapistName = trim(($therapistUser?->first_name ?? '').' '.($therapistUser?->last_name ?? ''));
                                            @endphp
                                            @if ($therapistName !== '')
                                                <a
                                                    href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => encrypt((int) $therapist->id)]) }}"
                                                    class="patients-page__link"
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    {{ $therapistUser?->first_name }} {{ $therapistUser?->last_name }}
                                                </a>
                                                <p class="patients-page__sub">{{ $therapist?->type?->value ?? '—' }}</p>
                                                @if ($user->patients->count() > 1)
                                                    <span style="display:inline-block;font-size:11px;background:#f3f4f6;color:#6b7280;border-radius:999px;padding:1px 6px;margin-top:2px;">+{{ $user->patients->count() - 1 }} more</span>
                                                @endif
                                            @else
                                                <span class="patients-page__muted">—</span>
                                            @endif
                                        @else
                                            <span class="patients-page__muted">—</span>
                                        @endif
                                    </td>
                                    <td class="patients-page__col-contact col-contact">
                                        <p class="patients-page__contact-email">
                                            {{ $user->email ?? '—' }}
                                        </p>
                                        <p class="patients-page__contact-phone">
                                            {{ $user->phone ?? '—' }}
                                        </p>
                                    </td>
                                    <td class="patients-page__col-status">
                                        <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                                            {{ $isActive ? 'Active' : 'Disabled' }}
                                        </span>
                                    </td>
                                    <td class="patients-page__col-actions">
                                        <div class="patients-page__row-actions" role="group">
                                            @if ($detailPatientId !== null)
                                                <a
                                                    class="patients-page__action-btn"
                                                    href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $detailPatientId]) }}"
                                                    aria-label="View details"
                                                >
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"/>
                                                        <circle cx="12" cy="12" r="3"/>
                                                    </svg>
                                                </a>
                                                <button
                                                    type="button"
                                                    class="patients-page__action-btn"
                                                    wire:click="editPatientComingSoon(@js($detailPatientId))"
                                                    aria-label="Edit"
                                                >
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M12 20h9"/>
                                                        <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                                    </svg>
                                                </button>
                                            @endif
                                            <button
                                                type="button"
                                                class="patients-page__action-btn patients-page__action-btn--trash"
                                                wire:click="openDeleteModal(@js(\App\Core\Support\EncryptedId::encode((int) $user->id)), @js($patientName))"
                                                aria-label="Delete patient"
                                            >
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M3 6h18"/>
                                                    <path d="M8 6V4h8v2"/>
                                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/>
                                                    <path d="M10 11v6"/>
                                                    <path d="M14 11v6"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <div class="patients-page__empty">
                                            <div class="patients-page__empty-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                                                    <circle cx="9" cy="7" r="4"/>
                                                    <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                                                </svg>
                                            </div>
                                            <p class="patients-page__empty-title">No patients found.</p>
                                            <p class="patients-page__empty-text">
                                                Patient accounts created by therapists will appear here.
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- ─── Mobile stacked cards (≤640px) ──────────────────────── --}}
                <div class="patients-mobile-cards">
                    @forelse ($patients as $user)
                        @php
                            $firstPatient = $user->patients->first();
                            $detailPatientId = $firstPatient !== null
                                ? \App\Core\Support\EncryptedId::encode((int) $firstPatient->id)
                                : null;
                            $isActive = $user->patients->contains('is_active', true);
                            $statusVariant = $isActive ? 'success' : 'neutral';
                            $patientName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
                            $patientName = $patientName !== '' ? $patientName : '—';
                            $initials = $user->initials() !== '' ? strtoupper($user->initials()) : '—';
                            $fileNo = $firstPatient?->file_no ?? '—';
                        @endphp
                        <article class="patients-mobile-cards__item">
                            <header class="patients-mobile-cards__head">
                                <span class="patients-page__avatar" aria-hidden="true">{{ $initials }}</span>
                                <div class="patients-mobile-cards__meta">
                                    @if ($detailPatientId !== null)
                                        <a
                                            href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $detailPatientId]) }}"
                                            class="patients-page__name-link patients-mobile-cards__name"
                                        >
                                            {{ $patientName }}
                                        </a>
                                    @else
                                        <span class="patients-page__name-link patients-mobile-cards__name">{{ $patientName }}</span>
                                    @endif
                                    <p class="patients-page__name-sub">{{ $fileNo }}</p>
                                </div>
                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                                    {{ $isActive ? 'Active' : 'Disabled' }}
                                </span>
                            </header>
                            <footer class="patients-mobile-cards__footer">
                                @if ($detailPatientId !== null)
                                    <a
                                        href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $detailPatientId]) }}"
                                        class="patients-page__action-btn"
                                        aria-label="View details"
                                    >
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"/>
                                            <circle cx="12" cy="12" r="3"/>
                                        </svg>
                                    </a>
                                    <button
                                        type="button"
                                        class="patients-page__action-btn"
                                        wire:click="editPatientComingSoon(@js($detailPatientId))"
                                        aria-label="Edit"
                                    >
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M12 20h9"/>
                                            <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                        </svg>
                                    </button>
                                    @if ($isActive)
                                        <button
                                            type="button"
                                            class="patients-page__action-btn patients-page__action-btn--danger"
                                            wire:click="disableAccountComingSoon(@js($detailPatientId))"
                                        >
                                            Disable
                                        </button>
                                    @else
                                        <button
                                            type="button"
                                            class="patients-page__action-btn"
                                            wire:click="enableAccountComingSoon(@js($detailPatientId))"
                                        >
                                            Enable
                                        </button>
                                    @endif
                                @endif
                            </footer>
                        </article>
                    @empty
                        <div class="patients-page__empty">
                            <p class="patients-page__empty-title">No patients found.</p>
                            <p class="patients-page__empty-text">
                                Patient accounts created by therapists will appear here.
                            </p>
                        </div>
                    @endforelse
                </div>
            </section>
        </div>

        <template x-teleport="body">
            <div
                class="tm-overlay"
                role="dialog"
                aria-modal="true"
                aria-labelledby="delete-patient-admin-title"
                x-bind:class="{ 'is-open': deleteModalOpen }"
                x-on:click.self="closeDeleteModal()"
                x-on:keydown.escape.window="deleteModalOpen && closeDeleteModal()"
                x-cloak
            >
                <div class="tm-modal tm-modal--confirm" x-on:click.stop>
                    <div class="tm-modal__header">
                        <div>
                            <h2 id="delete-patient-admin-title" class="tm-modal__title">Delete patient</h2>
                            <p class="tm-modal__subtitle">
                                You are about to remove
                                <strong>{{ $deletingPatientName !== '' ? $deletingPatientName : 'this patient' }}</strong>
                                from the system.
                            </p>
                        </div>
                        <button type="button" class="tm-modal__close" x-on:click="closeDeleteModal()" aria-label="Close">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                    <div class="tm-confirm-body">
                        <p class="tm-confirm-text">Type <strong class="tm-required">DELETE</strong> to confirm.</p>
                        <div class="tm-field" style="margin-top: 0.75rem;">
                            <label for="admin-delete-patient-confirm" class="tm-label">Confirmation</label>
                            <input
                                id="admin-delete-patient-confirm"
                                type="text"
                                wire:model="deleteConfirmText"
                                class="tm-input"
                                placeholder="Type DELETE here"
                                autocomplete="off"
                                style="font-family: ui-monospace, monospace; letter-spacing: 0.05em;"
                            >
                        </div>
                    </div>
                    <div class="tm-footer tm-footer--confirm">
                        <button type="button" class="tm-btn tm-btn--cancel" x-on:click="closeDeleteModal()">Cancel</button>
                        <button
                            type="button"
                            class="tm-btn tm-btn--danger"
                            wire:click="confirmDelete"
                            x-bind:disabled="deleteConfirmText !== 'DELETE'"
                        >
                            Delete patient
                        </button>
                    </div>
                </div>
            </div>
        </template>

        @include('filament.admin.pages.partials.add-patient-modal')
    </div>
</x-filament::page>
