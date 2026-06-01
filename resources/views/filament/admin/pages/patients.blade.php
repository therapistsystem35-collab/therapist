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

    <style>
        /* Tablet: hide Contact column only (override external 900px rule above 640px) */
        @media (min-width: 640px) and (max-width: 1023px) {
            .col-contact,
            .patients-page__col-contact { display: none !important; }
        }

        @media (min-width: 1024px) {
            .col-contact,
            .patients-page__col-contact { display: table-cell !important; }
        }

        /* Mobile: table ↔ cards */
        .admin-patients-cards { display: none; }

        @media (max-width: 639px) {
            .admin-patients-table { display: none; }
            .admin-patients-cards {
                display: flex;
                flex-direction: column;
                gap: 10px;
            }
        }

        @media (min-width: 640px) {
            .admin-patients-cards { display: none; }
            .admin-patients-table { display: block !important; }
        }

        .patient-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
        }

        .patient-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .patient-card-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .patient-card-body {
            font-size: 12px;
            color: #6b7280;
            margin-bottom: 12px;
            padding-left: 42px;
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .patient-card-actions {
            display: flex;
            gap: 8px;
            justify-content: flex-end;
            padding-top: 10px;
            border-top: 1px solid #f3f4f6;
        }

        .patient-card-null {
            color: #9ca3af;
        }

        /* Stat cards — mobile stack */
        @media (max-width: 639px) {
            .admin-stat-cards {
                grid-template-columns: 1fr;
            }
        }

        /* Toolbar — mobile stack */
        @media (max-width: 639px) {
            .admin-patients-toolbar {
                display: flex;
                flex-direction: column;
                gap: 8px;
            }

            .admin-patients-toolbar input,
            .admin-patients-toolbar select {
                width: 100%;
            }
        }

        /* Pagination — mobile */
        @media (max-width: 639px) {
            .admin-patients-pagination {
                flex-direction: column;
                align-items: center;
                gap: 8px;
                text-align: center;
            }

            .admin-patients-pagination nav > div:first-child {
                display: flex !important;
                justify-content: space-between;
                width: 100%;
            }

            .admin-patients-pagination nav > div:last-child {
                display: none !important;
            }

            .admin-patients-pagination [wire\\:key^="paginator-"] {
                display: none !important;
            }
        }

        @media (min-width: 640px) {
            .admin-patients-pagination nav > div:first-child {
                display: none !important;
            }

            .admin-patients-pagination nav > div:last-child {
                display: flex !important;
                flex: 1;
                align-items: center;
                justify-content: space-between;
                width: 100%;
            }
        }

        /* Bulk bar — mobile */
        @media (max-width: 639px) {
            .admin-bulk-bar {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }

            .admin-bulk-bar button {
                width: 100%;
                justify-content: center;
            }
        }

        /* Page actions — mobile */
        @media (max-width: 639px) {
            .admin-page-actions {
                flex-direction: column;
                width: 100%;
            }

            .admin-page-actions button,
            .admin-page-actions a {
                width: 100%;
                justify-content: center;
            }
        }
    </style>

    <div
        class="admin-page-shell"
        x-data="{
            createModalOpen: false,
            deleteModalOpen: @entangle('showDeleteModal'),
            blockedModalOpen: @entangle('showBlockedModal'),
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
        x-effect="document.body.style.overflow = (createModalOpen || deleteModalOpen || blockedModalOpen) ? 'hidden' : ''"
    >
        <div class="admin-page-shell__card patients-page">

            <header class="patients-page__header">
                <div class="patients-page__header-text">
                    <h1 class="patients-page__heading">Patients</h1>
                    <p class="patients-page__subheading">Manage patient accounts across the platform.</p>
                </div>
                <div class="patients-page__header-actions admin-page-actions">
                    <div class="patients-page__export-wrap">
                        <button
                            type="button"
                            class="patients-page__export-btn"
                            wire:click="exportExcel"
                            wire:loading.attr="disabled"
                            wire:target="exportExcel"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" wire:loading.remove wire:target="exportExcel">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                                <line x1="12" y1="18" x2="12" y2="12"/>
                                <polyline points="9 15 12 18 15 15"/>
                            </svg>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" wire:loading wire:target="exportExcel" class="patients-page__export-spinner">
                                <path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/>
                            </svg>
                            <span wire:loading.remove wire:target="exportExcel">Export Excel</span>
                            <span wire:loading wire:target="exportExcel">Generating…</span>
                        </button>
                        @if ($search || $therapistSearch || $statusFilter)
                            <span class="patients-page__export-note">Exporting filtered results</span>
                        @endif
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
                </div>
            </header>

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
            <section class="patients-page__toolbar admin-patients-toolbar" aria-label="Patient filters and search">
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

                <div class="patients-page__filter patients-page__filter--inline">
                    <span class="patients-page__show-label">Show</span>
                    <select
                        id="patient-per-page"
                        class="patients-page__select patients-page__select--compact"
                        wire:model.live="perPage"
                    >
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                    </select>
                </div>
            </section>

            {{-- ─── Table (desktop / tablet) ───────────────────────────── --}}
            <section class="patients-page__table-section tl-loading-table-anchor" aria-label="Patients table">
                <x-loading.table-overlay target="search,therapistSearch,statusFilter,perPage,nextPage,prevPage" />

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
                                                @if ($user->patients->count() > 1 && $detailPatientId !== null)
                                                    <a
                                                        href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $detailPatientId]) }}#assigned-therapists"
                                                        class="patients-page__more-therapists"
                                                        aria-label="View all assigned therapists"
                                                    >+{{ $user->patients->count() - 1 }} more</a>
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
                                                <a
                                                    class="patients-page__action-btn"
                                                    href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $detailPatientId, 'edit' => 'identity']) }}"
                                                    aria-label="Edit"
                                                >
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M12 20h9"/>
                                                        <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                                    </svg>
                                                </a>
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
                            $isActive = $user->patients->contains('is_active', true);
                            $statusVariant = $isActive ? 'success' : 'neutral';
                            $patientName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
                            $patientName = $patientName !== '' ? $patientName : '—';
                            $initials = $user->initials() !== '' ? strtoupper($user->initials()) : '—';
                            $fileNo = $firstPatient?->file_no ?? '—';
                            $firstRecord = $user->patients->first();
                            $therapist = $firstRecord?->therapist;
                            $therapistUser = $therapist?->user;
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
                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                                    {{ $isActive ? 'Active' : 'Disabled' }}
                                </span>
                            </div>
                            <div class="patient-card-body">
                                @if ($therapistName !== '')
                                    <span>{{ $therapistUser?->first_name }} {{ $therapistUser?->last_name }}</span>
                                    <span>
                                        {{ $therapist?->type?->value ?? '—' }}
                                        @if ($user->patients->count() > 1)
                                            <span class="patients-page__more-therapists">+{{ $user->patients->count() - 1 }} more</span>
                                        @endif
                                    </span>
                                @else
                                    <span class="patient-card-null">—</span>
                                @endif
                                <span class="{{ $user->email ? '' : 'patient-card-null' }}">{{ $user->email ?? '—' }}</span>
                                <span class="{{ $user->phone ? '' : 'patient-card-null' }}">{{ $user->phone ?? '—' }}</span>
                            </div>
                            <div class="patient-card-actions">
                                @if ($detailPatientId !== null)
                                    <a
                                        href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $detailPatientId]) }}"
                                        style="display:flex;align-items:center;gap:5px;padding:6px 14px;font-size:12px;border:1px solid #e5e7eb;border-radius:8px;background:#fff;color:#374151;cursor:pointer;text-decoration:none"
                                    >
                                        <span>👁</span> View
                                    </a>
                                @endif
                                <button
                                    type="button"
                                    wire:click="openDeleteModal(@js(\App\Core\Support\EncryptedId::encode((int) $user->id)), @js($patientName))"
                                    style="display:flex;align-items:center;gap:5px;padding:6px 14px;font-size:12px;border:1px solid #fecaca;border-radius:8px;background:#fff;color:#dc2626;cursor:pointer"
                                >
                                    <span>🗑</span> Delete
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

                <x-ui.pagination-footer
                    :total="$totalCount"
                    :per-page="$perPage"
                    :current-page="$currentPage"
                    :has-more="$patients->hasMorePages()"
                    :has-prev="$patients->previousCursor() !== null"
                    :next-cursor="$patients->nextCursor()?->encode() ?? ''"
                    :prev-cursor="$patients->previousCursor()?->encode() ?? ''"
                    on-next="nextPage"
                    on-prev="prevPage"
                    label="patients"
                />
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
                            <h2 id="blocked-delete-patient-admin-title" class="tm-modal__title">Cannot delete patient</h2>
                            <p class="tm-modal__subtitle">
                                This patient has clinical records (cases or sessions) on file.
                                Deleting them would destroy medical data that may be legally
                                required to retain.
                            </p>
                        </div>
                        <button type="button" class="tm-modal__close" wire:click="$set('showBlockedModal', false)" aria-label="Close">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                    <div class="tm-confirm-body">
                        <p class="tm-confirm-text">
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

        @include('filament.admin.pages.partials.add-patient-modal')
    </div>
</x-filament::page>
