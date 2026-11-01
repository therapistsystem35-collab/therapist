@php
    // Cache-bust on every CSS save so a stale browser cache can't render
    // the old class names against the new markup (which is what produced
    // the giant-SVG layout the first time this page was opened).
    $patientsCssVer = @filemtime(public_path('css/filament/Admin/Pages/patients.css')) ?: time();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/patients.css') }}?v={{ $patientsCssVer }}" rel="stylesheet">
    @endpush

    <div
        class="patients-page"
        x-data="{
            createModalOpen: false,
            patientSearchSubmitting: false,
            patientCreateSubmitting: false,
            patientStateSubmitting: false,
            forceCreateStateSubmitting: false,
            createPatientDirectlySubmitting: false,
            /**
             * Nested AdminPatientModal owns create / unlink / hard-delete state.
             * B1: island mounts on first open via ensureAdminPatientModalMounted.
             */
            patientModalWire() {
                const root = document.querySelector('[data-admin-patient-modal]');
                const el = root?.querySelector('[wire\\:id]') || (root?.hasAttribute('wire:id') ? root : null);
                if (!el || typeof Livewire === 'undefined') {
                    throw new Error('AdminPatientModal Livewire component not found');
                }

                const component = Livewire.find(el.getAttribute('wire:id'));
                if (!component) {
                    throw new Error('AdminPatientModal Livewire component not found');
                }

                return component;
            },
            async ensurePatientModalReady(maxAttempts = 40) {
                if (! $wire.adminPatientModalMounted) {
                    await $wire.ensureAdminPatientModalMounted();
                }

                for (let attempt = 0; attempt < maxAttempts; attempt += 1) {
                    try {
                        return this.patientModalWire();
                    } catch (error) {
                        await new Promise((resolve) => {
                            window.requestAnimationFrame(() => resolve());
                        });
                    }
                }

                throw new Error('AdminPatientModal Livewire component not found');
            },
            runWire(flag, callback) {
                return window.tlRunWire(this, flag, callback);
            },
            submitPatientSearch() {
                if (this.patientSearchSubmitting) return;
                this.patientSearchSubmitting = true;
                this.patientModalWire().searchPatient().finally(() => { this.patientSearchSubmitting = false; });
            },
            submitCreatePatient() {
                if (this.patientCreateSubmitting) return;
                this.patientCreateSubmitting = true;
                this.patientModalWire().createNewPatient().finally(() => { this.patientCreateSubmitting = false; });
            },
            resetPatientSearchState() {
                if (this.patientStateSubmitting) return;
                this.patientStateSubmitting = true;
                this.patientModalWire().resetSearchState().finally(() => { this.patientStateSubmitting = false; });
            },
            clearPatientModalBusyState() {
                this.patientSearchSubmitting = false;
                this.patientCreateSubmitting = false;
                this.patientStateSubmitting = false;
                this.forceCreateStateSubmitting = false;
                this.createPatientDirectlySubmitting = false;
            },
            async openAddPatientModal() {
                const modalWire = await this.ensurePatientModalReady();
                this.createModalOpen = true;
                if (typeof modalWire.resetAddModal === 'function') {
                    await modalWire.resetAddModal();
                }
                if (typeof Livewire !== 'undefined') {
                    Livewire.dispatch('open-admin-add-patient');
                }
            },
            closeCreateModal() {
                this.createModalOpen = false;
                this.clearPatientModalBusyState();
                try {
                    const modalWire = this.patientModalWire();
                    if (modalWire && typeof modalWire.resetAddModal === 'function') {
                        modalWire.resetAddModal();
                    }
                } catch (error) {
                    // Island not mounted — nothing to reset.
                }
            },
            async openDeletePatientModal(encryptedId, patientName, therapistName, relationshipCount) {
                const modalWire = await this.ensurePatientModalReady();
                await modalWire.call(
                    'openDeleteModal',
                    encryptedId,
                    patientName,
                    therapistName ?? '',
                    relationshipCount ?? 1,
                );
            },
            async openHardDeletePatientModal(encryptedId, patientName, therapistName) {
                const modalWire = await this.ensurePatientModalReady();
                await modalWire.call(
                    'openHardDeleteModal',
                    encryptedId,
                    patientName,
                    therapistName ?? '',
                );
            },
            filterApplySubmitting: false,
            filterClearSubmitting: false,
            submitApplyFilters() {
                return window.tlRunFilterApply(this, () => $wire.applyFilters(
                    document.getElementById('patient-search')?.value ?? '',
                    document.getElementById('therapist-search')?.value ?? '',
                    document.getElementById('patient-case-status-filter')?.value ?? '',
                    document.getElementById('patient-account-status-filter')?.value ?? '',
                ));
            },
            submitClearFilters() {
                return window.tlRunFilterClear(this, () => $wire.clearFilters());
            },
        }"
        x-on:close-admin-add-patient-modal.window="closeCreateModal()"
        x-effect="
            if (createModalOpen) {
                document.body.dataset.adminPatientCreateLock = '1';
                document.body.style.overflow = 'hidden';
            } else {
                delete document.body.dataset.adminPatientCreateLock;
                if (! document.body.dataset.adminPatientConfirmLock) {
                    document.body.style.overflow = '';
                }
            }
        "
    >
            <x-ui.admin-page-header
                title="Patients"
                subtitle="Manage patient accounts across the platform."
            >
                <x-slot:actions>
                    <div class="patients-page__header-actions admin-page-actions">
            <div class="patients-page__export-wrap">
                            <x-physio.export-form
                                route="filament.admin.exports.patients"
                                :fields="array_filter([
                                    'search' => $search !== '' ? $search : null,
                                    'therapist_search' => $therapistSearch !== '' ? $therapistSearch : null,
                                    'case_status' => in_array($caseStatusFilter, ['open', 'closed'], true) ? $caseStatusFilter : null,
                                    'account_status' => in_array($accountStatusFilter, ['active', 'disabled'], true) ? $accountStatusFilter : null,
                                ])"
                                icon-component="physio.icon"
                                label="Export Excel"
                            />
                            @if (
                                $search
                                || $therapistSearch
                                || (isset($caseStatusFilter) && $caseStatusFilter !== 'all' && $caseStatusFilter !== '')
                                || (isset($accountStatusFilter) && $accountStatusFilter !== 'all' && $accountStatusFilter !== '')
                            )
                                <span class="patients-page__export-note">Exporting filtered results</span>
                            @endif
                        </div>
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                            x-on:click="openAddPatientModal()"
                        >
                            <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Add patient</span>
                        </button>
                    </div>
                </x-slot:actions>
            </x-ui.admin-page-header>

            {{-- ─── Stat cards ─────────────────────────────────────────── --}}
            <section class="patients-page__stats admin-stat-cards" aria-label="Patient statistics">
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
                        <p class="patients-page__stat-label">Active accounts</p>
                        <span class="patients-page__stat-icon patients-page__stat-icon--success" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 6 9 17l-5-5"/>
                            </svg>
                        </span>
                    </div>
                    <p class="patients-page__stat-value">{{ number_format($stats['active']) }}</p>
                    <p class="patients-page__stat-meta">Can log in to the portal</p>
                </article>

                <article class="patients-page__stat">
                    <div class="patients-page__stat-head">
                        <p class="patients-page__stat-label">Open cases</p>
                        <span class="patients-page__stat-icon patients-page__stat-icon--info" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/>
                                <rect x="9" y="3" width="6" height="4" rx="1"/>
                            </svg>
                        </span>
                    </div>
                    <p class="patients-page__stat-value">{{ number_format($stats['open']) }}</p>
                    <p class="patients-page__stat-meta">At least one active injury</p>
                </article>

                <article class="patients-page__stat">
                    <div class="patients-page__stat-head">
                        <p class="patients-page__stat-label">Closed cases</p>
                        <span class="patients-page__stat-icon patients-page__stat-icon--muted" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/>
                                <rect x="9" y="3" width="6" height="4" rx="1"/>
                                <path d="m9 14 2 2 4-4"/>
                            </svg>
                        </span>
                    </div>
                    <p class="patients-page__stat-value">{{ number_format($stats['closed']) }}</p>
                    <p class="patients-page__stat-meta">No active injuries</p>
                </article>
            </section>

            {{-- ─── Toolbar (draft inputs live-sync; Apply copies → query) ─ --}}
            <section class="patients-page__toolbar admin-patients-toolbar" aria-label="Patient filters and search">
                <div class="patients-page__filterbar">
                    <div class="patients-page__filterbar-left" role="group" aria-label="Filter controls">
                        <div class="patients-page__filter patients-page__filterbar-search">
                            <label class="patients-page__label" for="patient-search">Search patients</label>
                            <input
                                id="patient-search"
                                type="search"
                                class="patients-page__input"
                                placeholder="Name, email, or phone..."
                                wire:model.live.debounce.300ms="draftSearch"
                                x-on:keydown.enter.prevent="submitApplyFilters()"
                            />
                        </div>

                        <div class="patients-page__filter patients-page__filterbar-search">
                            <label class="patients-page__label" for="therapist-search">Therapist</label>
                            <input
                                id="therapist-search"
                                type="search"
                                class="patients-page__input"
                                placeholder="Name, phone, or email..."
                                wire:model.live.debounce.300ms="draftTherapistSearch"
                                x-on:keydown.enter.prevent="submitApplyFilters()"
                                aria-describedby="therapist-search-hint"
                            />
                            <p id="therapist-search-hint" class="patients-page__filter-hint patients-page__filter-hint--sr-only">
                                Free-text filter — type to match; picking a suggestion is optional.
                            </p>
                        </div>

                        <div class="patients-page__filter patients-page__filterbar-select">
                            <label class="patients-page__label" for="patient-case-status-filter">Case status</label>
                            <select
                                id="patient-case-status-filter"
                                class="patients-page__select"
                                wire:model.live="draftCaseStatusFilter"
                            >
                                <option value="all">All cases</option>
                                <option value="open">Open</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>

                        <div class="patients-page__filter patients-page__filterbar-select">
                            <label class="patients-page__label" for="patient-account-status-filter">Account status</label>
                            <select
                                id="patient-account-status-filter"
                                class="patients-page__select"
                                wire:model.live="draftAccountStatusFilter"
                            >
                                <option value="all">All accounts</option>
                                <option value="active">Active</option>
                                <option value="disabled">Disabled</option>
                            </select>
                        </div>

                        <div class="patients-page__filter patients-page__filterbar-actions">
                            <span class="patients-page__label patients-page__label--spacer" aria-hidden="true">&nbsp;</span>
                            <div class="patients-page__filter-actions">
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                                    x-on:click="submitApplyFilters()"
                                    x-bind:disabled="filterApplySubmitting"
                                    wire:loading.attr="disabled"
                                    wire:target="applyFilters,clearFilters"
                                >
                                    <span class="pcd-btn__label">Apply</span>
                                </button>
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                    x-on:click="submitClearFilters()"
                                    x-bind:disabled="filterClearSubmitting"
                                    wire:loading.attr="disabled"
                                    wire:target="applyFilters,clearFilters"
                                >
                                    <span class="pcd-btn__label">Clear</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ─── Table (desktop / tablet) ───────────────────────────── --}}
            <section class="patients-page__table-section tl-loading-table-anchor" aria-label="Patients table">
                <x-loading.table-overlay target="applyFilters,clearFilters,gotoPage" />

                @if ($totalCount > 0)
                <div class="patients-table-wrap admin-patients-table">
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
                            @foreach ($patients as $user)
                                @php
                                    $firstPatient = $user->patients->first();
                                    $detailPatientId = $firstPatient !== null
                                        ? \App\Core\Support\EncryptedId::encode((int) $firstPatient->id)
                                        : null;
                                    $patientDetailsUrl = $detailPatientId !== null
                                        ? \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $detailPatientId])
                                        : null;
                                    $firstTherapistUser = $firstPatient?->therapist;
                                    $firstTherapistProfile = $firstTherapistUser?->therapistProfile;
                                    $therapistName = trim(($firstTherapistUser?->first_name ?? '').' '.($firstTherapistUser?->last_name ?? ''));
                                    $listStatus = \App\Domains\Patients\Presenters\AdminPatientListStatus::fromUser($user);
                                    $hasOpenCase = $listStatus->caseStatus === 'Open';
                                    $caseStatusVariant = $listStatus->caseVariant;
                                    $isActive = $listStatus->accountStatus === 'Active';
                                    $accountStatusVariant = $listStatus->accountVariant;
                                    $patientName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
                                    $patientName = $patientName !== '' ? $patientName : '—';
                                    $initials = $user?->initials() ?? '';
                                    $initials = $initials !== '' ? $initials : '—';
                                    $fileNo = $firstPatient?->file_no ?? '—';
                                    $usesGuardianPhone = $listStatus->usesGuardianPhone;
                                    $contactPhone = $listStatus->contactPhone;
                                @endphp
                                <tr
                                    @if ($patientDetailsUrl !== null)
                                        class="patients-page__row patients-page__row--clickable"
                                        role="link"
                                        tabindex="0"
                                        data-href="{{ $patientDetailsUrl }}"
                                        aria-label="View {{ $patientName }}"
                                        x-on:click="if ($event.target.closest('a, button, input, label, summary, .patients-page__row-actions')) return; window.location.href = $el.dataset.href;"
                                        x-on:keydown="if ($event.key !== 'Enter' && $event.key !== ' ') return; if ($event.target !== $el) return; $event.preventDefault(); window.location.href = $el.dataset.href;"
                                    @else
                                        class="patients-page__row"
                                    @endif
                                >
                                    <td class="patients-page__col-patient">
                                        <div class="patients-page__name">
                                            <span class="patients-page__avatar" aria-hidden="true">
                                                {{ $initials }}
                                            </span>
                                            <div class="patients-page__name-meta">
                                                <p class="patients-page__name-title">
                                                    @if ($patientDetailsUrl !== null)
                                                        <a
                                                            href="{{ $patientDetailsUrl }}"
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
                                        @if ($firstPatient !== null)
                                            @if ($therapistName !== '' && $firstTherapistProfile !== null)
                                                <a
                                                    href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => encrypt((int) $firstTherapistProfile->id)]) }}"
                                                    class="patients-page__link"
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    {{ $firstTherapistUser?->first_name }} {{ $firstTherapistUser?->last_name }}
                                                </a>
                                                <p class="patients-page__sub">{{ $firstTherapistProfile->type?->value ?? '—' }}</p>
                                                @if ($user->patients->count() > 1 && $detailPatientId !== null)
                                                    <a
                                                        href="{{ $patientDetailsUrl }}#assigned-therapists"
                                                        class="patients-page__more-therapists"
                                                        aria-label="View all assigned therapists"
                                                    >+{{ $user->patients->count() - 1 }} more</a>
                                                @endif
                                            @elseif ($therapistName !== '')
                                                <span class="patients-page__link">{{ $therapistName }}</span>
                                                <p class="patients-page__sub">{{ $firstTherapistProfile?->type?->value ?? '—' }}</p>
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
                                            @phoneDisplay($contactPhone, '—')
                                            @if ($usesGuardianPhone)
                                                <span class="patients-page__contact-kind">Guardian</span>
                                            @endif
                                        </p>
                                    </td>
                                    <td class="patients-page__col-status">
                                        <div class="patients-page__status-badges">
                                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $caseStatusVariant }}" title="Case status">
                                                {{ $hasOpenCase ? 'Open' : 'Closed' }}
                                            </span>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $accountStatusVariant }}" title="Account status">
                                                {{ $isActive ? 'Active' : 'Disabled' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="patients-page__col-actions">
                                        <div class="patients-page__row-actions" role="group">
                                            @if ($detailPatientId !== null && $patientDetailsUrl !== null)
                                                <a
                                                    class="pcd-icon-btn pcd-icon-btn--edit"
                                                    href="{{ $patientDetailsUrl }}"
                                                    aria-label="View details"
                                                >
                                                    <x-physio.icon name="eye" class="pcd-icon" aria-hidden="true" />
                                                </a>
                                                <a
                                                    class="pcd-icon-btn pcd-icon-btn--edit"
                                                    href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $detailPatientId, 'edit' => 'identity']) }}"
                                                    aria-label="Edit"
                                                >
                                                    <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                                                </a>
                                                <button
                                                    type="button"
                                                    class="pcd-icon-btn pcd-icon-btn--danger"
                                                    x-on:click="openDeletePatientModal(@js($detailPatientId), @js($patientName), @js($therapistName), @js($user->patients->count()))"
                                                    aria-label="Unlink from therapist"
                                                >
                                                    <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                                                </button>
                                                <button
                                                    type="button"
                                                    class="pcd-icon-btn pcd-icon-btn--danger"
                                                    x-on:click="openHardDeletePatientModal(@js($detailPatientId), @js($patientName), @js($therapistName))"
                                                    aria-label="Permanently delete patient account"
                                                    title="Permanently delete patient account"
                                                >
                                                    <x-heroicon-o-x-circle class="pcd-icon" aria-hidden="true" />
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- ─── Mobile stacked cards (<640px) ──────────────────────── --}}
                <div class="admin-patients-cards">
                    @foreach ($patients as $user)
                        @php
                            $firstPatient = $user->patients->first();
                            $detailPatientId = $firstPatient !== null
                                ? \App\Core\Support\EncryptedId::encode((int) $firstPatient->id)
                                : null;
                            $listStatus = \App\Domains\Patients\Presenters\AdminPatientListStatus::fromUser($user);
                            $hasOpenCase = $listStatus->caseStatus === 'Open';
                            $caseStatusVariant = $listStatus->caseVariant;
                            $isActive = $listStatus->accountStatus === 'Active';
                            $accountStatusVariant = $listStatus->accountVariant;
                            $patientName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
                            $patientName = $patientName !== '' ? $patientName : '—';
                            $initials = $user?->initials() ?? '';
                            $initials = $initials !== '' ? $initials : '—';
                            $fileNo = $firstPatient?->file_no ?? '—';
                            $firstRecord = $user->patients->first();
                            $therapist = $firstRecord?->therapist;
                            $therapistUser = $therapist;
                            $therapistName = trim(($therapistUser?->first_name ?? '').' '.($therapistUser?->last_name ?? ''));
                        @endphp
                        <div class="patient-card">
                            <div class="patient-card-header">
                                <div class="patient-card-left">
                                    <span class="patients-page__avatar" aria-hidden="true">{{ $initials }}</span>
                                    <div>
                                        <p class="patients-page__name-title m-0 text-sm font-semibold text-gray-900 dark:text-white">{{ $patientName }}</p>
                                        <p class="patients-page__name-sub mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $fileNo }}</p>
                                    </div>
                                </div>
                                <div class="patients-page__status-badges">
                                    <span class="admin-dashboard__badge admin-dashboard__badge--{{ $caseStatusVariant }}" title="Case status">
                                        {{ $hasOpenCase ? 'Open' : 'Closed' }}
                                    </span>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--{{ $accountStatusVariant }}" title="Account status">
                                        {{ $isActive ? 'Active' : 'Disabled' }}
                                    </span>
                                </div>
                            </div>
                            <div class="patient-card-body">
                                @if ($therapistName !== '')
                                    <span>{{ $therapistUser?->first_name }} {{ $therapistUser?->last_name }}</span>
                                    <span>
                                        {{ $therapist?->therapistProfile?->type?->value ?? '—' }}
                                        @if ($user->patients->count() > 1)
                                            <span class="patients-page__more-therapists">+{{ $user->patients->count() - 1 }} more</span>
                                        @endif
                                    </span>
                                @else
                                    <span class="patient-card-null">—</span>
                                @endif
                                <span class="{{ $user->email ? '' : 'patient-card-null' }}">{{ $user->email ?? '—' }}</span>
                                <span class="{{ $user->phone ? '' : 'patient-card-null' }}">@phoneDisplay($user->phone ?? null, '—')</span>
                            </div>
                            <div class="patient-card-actions">
                                @if ($detailPatientId !== null)
                                    <a
                                        href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $detailPatientId]) }}"
                                        class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                    >
                                        <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                        <span class="pcd-btn__label">View</span>
                                    </a>
                                @endif
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit"
                                    x-on:click="openDeletePatientModal(@js($detailPatientId), @js($patientName), @js($therapistName ?? ''), @js($user->patients->count()))"
                                >
                                    <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    <span class="pcd-btn__label">Unlink</span>
                                </button>
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit"
                                    x-on:click="openHardDeletePatientModal(@js($detailPatientId), @js($patientName), @js($therapistName ?? ''))"
                                >
                                    <x-heroicon-o-x-circle class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    <span class="pcd-btn__label">Delete permanently</span>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>

                @else
                <x-ui.empty-state
                    title="No patients found."
                    description="Try adjusting your search or filters."
                    icon="users"
                />
                @endif

                <div class="patients-page__pagination">
                    <x-ui.pagination-numbered
                        :total="$patients->total()"
                        :per-page="$patients->perPage()"
                        :current-page="$patients->currentPage()"
                        :last-page="$patients->lastPage()"
                        label="patients"
                    />
                </div>
            </section>

        {{--
            Patient create / unlink / hard-delete modals.
            Nested AdminPatientModal owns form + confirm state (B1: mount on first open).
            Alpine `createModalOpen` on this page wrapper remains the visibility
            source of truth for Add Patient; open also Livewire.dispatch('open-admin-add-patient').
        --}}
        <div data-admin-patient-modal>
            @if ($adminPatientModalMounted)
                @livewire(\App\Filament\Admin\Livewire\AdminPatientModal::class, key('admin-patient-modal'))
            @endif
        </div>
    </div>
</x-filament::page>
