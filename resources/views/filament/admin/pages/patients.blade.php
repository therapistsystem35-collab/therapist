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
            deleteModalOpen: @entangle('showDeleteModal'),
            blockedModalOpen: @entangle('showBlockedModal'),
            deleteConfirmText: @entangle('deleteConfirmText'),
            hardDeleteModalOpen: @entangle('showHardDeleteModal'),
            hardDeleteConfirmText: @entangle('hardDeleteConfirmText'),
            hardDeleteRequiresGuardianAck: @entangle('hardDeleteRequiresGuardianAck'),
            hardDeleteGuardianAcknowledged: @entangle('hardDeleteGuardianAcknowledged'),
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
            closeCreateModal() {
                this.createModalOpen = false;
                this.clearPatientModalBusyState();
                $wire.resetAddModal();
            },
            closeDeleteModal() {
                this.deleteModalOpen = false;
                $wire.closeDeleteModal();
            },
            closeHardDeleteModal() {
                this.hardDeleteModalOpen = false;
                $wire.closeHardDeleteModal();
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
        x-effect="document.body.style.overflow = (createModalOpen || deleteModalOpen || blockedModalOpen || hardDeleteModalOpen) ? 'hidden' : ''"
    >
            <x-ui.admin-page-header
                title="Patients"
                subtitle="Manage patient accounts across the platform."
            >
                <x-slot:actions>
                    <div class="patients-page__header-actions admin-page-actions">
                        <div class="patients-page__export-wrap">
                            <a
                                href="{{ route('filament.admin.exports.patients', array_filter([
                                    'search' => $search !== '' ? $search : null,
                                    'therapist_search' => $therapistSearch !== '' ? $therapistSearch : null,
                                    'case_status' => in_array($caseStatusFilter, ['open', 'closed'], true) ? $caseStatusFilter : null,
                                    'account_status' => in_array($accountStatusFilter, ['active', 'disabled'], true) ? $accountStatusFilter : null,
                                ])) }}"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit"
                            >
                                <x-physio.icon name="download" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Export Excel</span>
                            </a>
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
                            x-on:click="createModalOpen = true"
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
                                    $hasOpenCase = (bool) ($user->has_open_case ?? false);
                                    $caseStatusVariant = $hasOpenCase ? 'warning' : 'neutral';
                                    $isActive = (bool) $user->is_active;
                                    $accountStatusVariant = $isActive ? 'success' : 'neutral';
                                    $patientName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
                                    $patientName = $patientName !== '' ? $patientName : '—';
                                    $initials = $user->initials() !== '' ? strtoupper($user->initials()) : '—';
                                    $fileNo = $firstPatient?->file_no ?? '—';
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
                                            @phoneDisplay($user->phone ?? null, '—')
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
                                                    wire:click="openDeleteModal(@js($detailPatientId), @js($patientName), @js($therapistName), @js($user->patients->count()))"
                                                    aria-label="Unlink from therapist"
                                                >
                                                    <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                                                </button>
                                                <button
                                                    type="button"
                                                    class="pcd-icon-btn pcd-icon-btn--danger"
                                                    wire:click="openHardDeleteModal(@js($detailPatientId), @js($patientName), @js($therapistName))"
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
                            $hasOpenCase = (bool) ($user->has_open_case ?? false);
                            $caseStatusVariant = $hasOpenCase ? 'warning' : 'neutral';
                            $isActive = (bool) $user->is_active;
                            $accountStatusVariant = $isActive ? 'success' : 'neutral';
                            $patientName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
                            $patientName = $patientName !== '' ? $patientName : '—';
                            $initials = $user->initials() !== '' ? strtoupper($user->initials()) : '—';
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
                                        <p class="patients-page__name-title" style="margin:0;font-size:14px;font-weight:600;color:#111827">{{ $patientName }}</p>
                                        <p class="patients-page__name-sub" style="margin:2px 0 0">{{ $fileNo }}</p>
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
                                    wire:click="openDeleteModal(@js($detailPatientId), @js($patientName), @js($therapistName ?? ''), @js($user->patients->count()))"
                                >
                                    <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    <span class="pcd-btn__label">Unlink</span>
                                </button>
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit"
                                    wire:click="openHardDeleteModal(@js($detailPatientId), @js($patientName), @js($therapistName ?? ''))"
                                >
                                    <x-heroicon-o-x-circle class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    <span class="pcd-btn__label">Delete permanently</span>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>

                @else
                <div class="patients-page__empty patients-page__empty--standalone">
                    <div class="patients-page__empty-icon patients-page__empty-icon--lg" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                        </svg>
                    </div>
                    <p class="patients-page__empty-title">No patients found.</p>
                    <p class="patients-page__empty-text">Try adjusting your search or filters.</p>
                </div>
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
                            <h2 id="delete-patient-admin-title" class="tm-modal__title">Unlink from therapist</h2>
                            <p class="tm-modal__subtitle">
                                You are about to remove
                                <strong>{{ $deletingPatientName !== '' ? $deletingPatientName : 'this patient' }}</strong>
                                @if ($deletingTherapistName !== '')
                                    from <strong>{{ $deletingTherapistName }}</strong>'s patient list
                                @else
                                    from this therapist's patient list
                                @endif
                                . Their user account and clinical history are preserved unless this was their last therapist link.
                            </p>
                            @if ($deletingRelationshipCount > 1)
                                <p class="tm-modal__subtitle" style="margin-top:0.5rem;color:#6b7280;">
                                    This person has {{ $deletingRelationshipCount }} therapist relationships. Only this one will be unlinked. Use patient details to manage other relationships.
                                </p>
                            @endif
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
                            Unlink from therapist
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <template x-teleport="body">
            <div
                class="tm-overlay"
                role="dialog"
                aria-modal="true"
                aria-labelledby="blocked-delete-patient-admin-title"
                x-bind:class="{ 'is-open': blockedModalOpen }"
                x-on:click.self="blockedModalOpen = false"
                x-on:keydown.escape.window="blockedModalOpen && (blockedModalOpen = false)"
                x-cloak
            >
                <div class="tm-modal tm-modal--confirm" x-on:click.stop>
                    <div class="tm-modal__header">
                        <div>
                            <h2 id="blocked-delete-patient-admin-title" class="tm-modal__title">Cannot unlink patient</h2>
                            <p class="tm-modal__subtitle">This patient stays on the therapist list</p>
                        </div>
                        <button type="button" class="tm-modal__close" wire:click="$set('showBlockedModal', false)" aria-label="Close">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                    <div class="tm-confirm-body">
                        <div class="tm-confirm-notice tm-confirm-notice--warn">
                            <span class="tm-confirm-notice__icon" aria-hidden="true">
                                <x-heroicon-o-exclamation-triangle class="size-5" />
                            </span>
                            <div class="tm-confirm-notice__body">
                                <p class="tm-confirm-text">This patient cannot be removed because:</p>
                                @if ($unlinkBlockedReasons !== [])
                                    <ul class="tm-confirm-notice__list">
                                        @foreach ($unlinkBlockedReasons as $reason)
                                            <li>{{ $reason }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    <p class="tm-confirm-text">
                                        {{ $unlinkBlockedMessage !== '' ? $unlinkBlockedMessage : 'This patient has clinical records linked to this therapist relationship and cannot be removed.' }}
                                    </p>
                                @endif
                            </div>
                        </div>
                        <p class="tm-confirm-hint">
                            To remove this patient's access, disable their account instead.
                            The therapist's records remain intact.
                        </p>
                    </div>
                    <div class="tm-footer tm-footer--confirm">
                        <button type="button" class="tm-btn tm-btn--primary" wire:click="$set('showBlockedModal', false)">
                            Understood
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <template x-teleport="body">
            <div
                class="tm-overlay"
                role="dialog"
                aria-modal="true"
                aria-labelledby="hard-delete-patient-admin-title"
                x-bind:class="{ 'is-open': hardDeleteModalOpen }"
                x-on:click.self="closeHardDeleteModal()"
                x-on:keydown.escape.window="hardDeleteModalOpen && closeHardDeleteModal()"
                x-cloak
            >
                <div class="tm-modal tm-modal--confirm" x-on:click.stop>
                    <div class="tm-modal__header">
                        <div>
                            <h2 id="hard-delete-patient-admin-title" class="tm-modal__title">Permanently delete patient account</h2>
                            <p class="tm-modal__subtitle">
                                You are about to permanently delete
                                <strong>{{ $hardDeletingPatientName !== '' ? $hardDeletingPatientName : 'this patient' }}</strong>'s
                                entire account — every therapist relationship, not just this one. This cannot be undone.
                            </p>
                        </div>
                        <button type="button" class="tm-modal__close" x-on:click="closeHardDeleteModal()" aria-label="Close">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                    <div class="tm-confirm-body">
                        @php
                            $s = $hardDeleteSummary;
                            $relationshipCount = max(1, (int) ($s['relationship_count'] ?? 1));
                            $totalDocuments = (int) ($s['patient_documents'] ?? 0) + (int) ($s['injury_documents'] ?? 0) + (int) ($s['session_documents'] ?? 0);
                            $hasClinicalHistory = (int) ($s['medical_history'] ?? 0) > 0
                                || (int) ($s['medication_history'] ?? 0) > 0
                                || (int) ($s['surgical_history'] ?? 0) > 0
                                || (int) ($s['previous_rehabilitation'] ?? 0) > 0;
                            $hasAnyFootprint = ($s['injuries'] ?? 0) > 0
                                || ($s['sessions'] ?? 0) > 0
                                || $totalDocuments > 0
                                || ($s['appointment_schedules'] ?? 0) > 0
                                || ($s['form_entries'] ?? 0) > 0
                                || $hasClinicalHistory
                                || ($s['reminders'] ?? 0) > 0
                                || ($s['notifications'] ?? 0) > 0;
                        @endphp
                        <div class="tm-confirm-notice tm-confirm-notice--warn">
                            <span class="tm-confirm-notice__icon" aria-hidden="true">
                                <x-heroicon-o-exclamation-triangle class="size-5" />
                            </span>
                            <div class="tm-confirm-notice__body">
                                <p class="tm-confirm-text">
                                    This will permanently delete, across {{ $relationshipCount }}
                                    {{ $relationshipCount === 1 ? 'therapist relationship' : 'therapist relationships' }}:
                                </p>
                                @if ($hasAnyFootprint)
                                    <ul class="tm-confirm-notice__list">
                                        @if (($s['injuries'] ?? 0) > 0)
                                            <li>{{ $s['injuries'] }} {{ $s['injuries'] === 1 ? 'case' : 'cases' }}</li>
                                        @endif
                                        @if (($s['sessions'] ?? 0) > 0)
                                            <li>{{ $s['sessions'] }} {{ $s['sessions'] === 1 ? 'session' : 'sessions' }}</li>
                                        @endif
                                        @if ($totalDocuments > 0)
                                            <li>{{ $totalDocuments }} {{ $totalDocuments === 1 ? 'document' : 'documents' }}</li>
                                        @endif
                                        @if (($s['exercise_documents'] ?? 0) > 0)
                                            <li>
                                                {{ $s['exercise_documents'] }}
                                                {{ $s['exercise_documents'] === 1 ? 'exercise attachment' : 'exercise attachments' }}
                                                used in sessions (not deleted — shared library content)
                                            </li>
                                        @endif
                                        @if (($s['appointment_schedules'] ?? 0) > 0)
                                            <li>{{ $s['appointment_schedules'] }} {{ $s['appointment_schedules'] === 1 ? 'appointment' : 'appointments' }}</li>
                                        @endif
                                        @if (($s['form_entries'] ?? 0) > 0)
                                            <li>{{ $s['form_entries'] }} {{ $s['form_entries'] === 1 ? 'form entry' : 'form entries' }}</li>
                                        @endif
                                        @if ($hasClinicalHistory)
                                            <li>full medical history</li>
                                        @endif
                                        @if (($s['reminders'] ?? 0) > 0)
                                            <li>{{ $s['reminders'] }} {{ $s['reminders'] === 1 ? 'reminder' : 'reminders' }}</li>
                                        @endif
                                        @if (($s['notifications'] ?? 0) > 0)
                                            <li>{{ $s['notifications'] }} {{ $s['notifications'] === 1 ? 'notification' : 'notifications' }}</li>
                                        @endif
                                    </ul>
                                @else
                                    <p class="tm-confirm-text">No clinical records, documents, or appointments are on file for this patient.</p>
                                @endif
                            </div>
                        </div>

                        @if (($s['guardian_of_others_count'] ?? 0) > 0)
                            <div class="tm-confirm-notice tm-confirm-notice--warn" style="margin-top: 0.75rem;">
                                <span class="tm-confirm-notice__icon" aria-hidden="true">
                                    <x-heroicon-o-exclamation-triangle class="size-5" />
                                </span>
                                <div class="tm-confirm-notice__body">
                                    <p class="tm-confirm-text">
                                        This person is also a guardian for {{ $s['guardian_of_others_count'] }}
                                        other {{ $s['guardian_of_others_count'] === 1 ? 'patient' : 'patients' }}.
                                        @if (($s['sole_guardian_of_others_count'] ?? 0) > 0)
                                            {{ $s['sole_guardian_of_others_count'] }}
                                            {{ $s['sole_guardian_of_others_count'] === 1 ? 'of them has' : 'of them have' }}
                                            no other active guardian.
                                        @endif
                                    </p>
                                    <label style="display:flex;align-items:flex-start;gap:0.5rem;margin-top:0.5rem;">
                                        <input
                                            type="checkbox"
                                            wire:model="hardDeleteGuardianAcknowledged"
                                            style="margin-top:0.2rem;"
                                        >
                                        <span class="tm-confirm-text">I understand this will remove their guardian access for these dependents.</span>
                                    </label>
                                </div>
                            </div>
                        @endif

                        <p class="tm-confirm-text" style="margin-top: 0.75rem;">Type <strong class="tm-required">DELETE</strong> to confirm.</p>
                        <div class="tm-field" style="margin-top: 0.75rem;">
                            <label for="admin-hard-delete-patient-confirm" class="tm-label">Confirmation</label>
                            <input
                                id="admin-hard-delete-patient-confirm"
                                type="text"
                                wire:model="hardDeleteConfirmText"
                                class="tm-input"
                                placeholder="Type DELETE here"
                                autocomplete="off"
                                style="font-family: ui-monospace, monospace; letter-spacing: 0.05em;"
                            >
                        </div>
                    </div>
                    <div class="tm-footer tm-footer--confirm">
                        <button type="button" class="tm-btn tm-btn--cancel" x-on:click="closeHardDeleteModal()">Cancel</button>
                        <button
                            type="button"
                            class="tm-btn tm-btn--danger"
                            wire:click="confirmHardDelete"
                            x-bind:disabled="hardDeleteConfirmText !== 'DELETE' || (hardDeleteRequiresGuardianAck && !hardDeleteGuardianAcknowledged)"
                        >
                            Permanently delete
                        </button>
                    </div>
                </div>
            </div>
        </template>

        @include('filament.admin.pages.partials.add-patient-modal')
    </div>
</x-filament::page>
