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
            isSelected(id) { return ($wire.selectedIds || []).includes(id) },
            toggleSelected(id, checked) {
                const ids = Array.from($wire.selectedIds || []);
                const idx = ids.indexOf(id);
                if (checked && idx === -1) ids.push(id);
                if (! checked && idx !== -1) ids.splice(idx, 1);
                $wire.set('selectedIds', ids);
            },
            deleteModalOpen: @entangle('showDeleteModal'),
            deleteConfirmText: @entangle('deleteConfirmText'),
            addPanelOpen: @entangle('showAddPatient'),
            closeDeleteModal() {
                this.deleteModalOpen = false;
                $wire.closeDeleteModal();
            },
        }"
        x-effect="document.body.style.overflow = (deleteModalOpen || addPanelOpen) ? 'hidden' : ''"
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
                    x-on:click="addPanelOpen = true; $wire.openAddPatient()"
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
                        placeholder="Search by name, email or patient ID..."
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
            </section>

            {{-- ─── Bulk action bar (renders only when ≥1 row is checked) --}}
            @if (count($selectedIds) > 0)
                <section class="patients-page__bulk" role="region" aria-label="Bulk actions">
                    <div class="patients-page__bulk-left">
                        <span class="patients-page__bulk-count">
                            {{ count($selectedIds) }} selected
                        </span>
                        <button
                            type="button"
                            class="patients-page__bulk-btn"
                            wire:click="bulkEnableComingSoon"
                        >
                            Enable accounts
                        </button>
                        <button
                            type="button"
                            class="patients-page__bulk-btn patients-page__bulk-btn--danger"
                            wire:click="bulkDisableComingSoon"
                        >
                            Disable accounts
                        </button>
                    </div>
                    <button
                        type="button"
                        class="patients-page__bulk-clear"
                        wire:click="clearSelection"
                    >
                        Clear
                    </button>
                </section>
            @endif

            {{-- ─── Table (desktop / tablet) ───────────────────────────── --}}
            <section class="patients-page__table-section" aria-label="Patients table">
                <div class="patients-table-wrap">
                    <table class="patients-page__table">
                        <thead>
                            <tr>
                                <th class="patients-page__col-check" aria-label="Select"></th>
                                <th class="patients-page__col-patient">Patient</th>
                                <th class="patients-page__col-therapist">Assigned therapist</th>
                                <th class="patients-page__col-contact col-contact">Contact</th>
                                <th class="patients-page__col-status">Status</th>
                                <th class="patients-page__col-actions" aria-label="Actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($patients as $patient)
                                @php
                                    $statusKey = strtolower($patient['status'] ?? '');
                                    $statusVariant = $statusKey === 'active' ? 'success' : 'neutral';
                                @endphp
                                <tr>
                                    <td class="patients-page__col-check">
                                        <input
                                            type="checkbox"
                                            class="patients-page__checkbox"
                                            value="{{ $patient['encrypted_id'] }}"
                                            :checked="isSelected(@js($patient['encrypted_id']))"
                                            x-on:change="toggleSelected(@js($patient['encrypted_id']), $event.target.checked)"
                                            aria-label="Select {{ $patient['name'] }}"
                                        />
                                    </td>
                                    <td class="patients-page__col-patient">
                                        <div class="patients-page__name">
                                            <span class="patients-page__avatar" aria-hidden="true">
                                                {{ $patient['initials'] }}
                                            </span>
                                            <div class="patients-page__name-meta">
                                                <p class="patients-page__name-title">
                                                    <a
                                                        href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $patient['encrypted_id']]) }}"
                                                        class="patients-page__name-link"
                                                    >
                                                        {{ $patient['name'] }}
                                                    </a>
                                                </p>
                                                <p class="patients-page__name-sub">
                                                    {{ $patient['file_no'] }}
                                                    @if (! empty($patient['discipline']))
                                                        <span class="patients-page__chip">{{ $patient['discipline'] }}</span>
                                                    @endif
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="patients-page__col-therapist">
                                        @if (! empty($patient['therapist_name']))
                                            <a
                                                href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => $patient['therapist_encrypted_id']]) }}"
                                                class="patients-page__link"
                                                target="_blank"
                                                rel="noopener"
                                            >
                                                {{ $patient['therapist_name'] }}
                                            </a>
                                            @if (! empty($patient['therapist_discipline']))
                                                <p class="patients-page__sub">{{ $patient['therapist_discipline'] }}</p>
                                            @endif
                                        @else
                                            <span class="patients-page__muted">—</span>
                                        @endif
                                    </td>
                                    <td class="patients-page__col-contact col-contact">
                                        <p class="patients-page__contact-email">
                                            {{ $patient['email'] ?? '—' }}
                                        </p>
                                        <p class="patients-page__contact-phone">
                                            {{ $patient['phone'] ?? '—' }}
                                        </p>
                                    </td>
                                    <td class="patients-page__col-status">
                                        <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                                            {{ $patient['status'] }}
                                        </span>
                                    </td>
                                    <td class="patients-page__col-actions">
                                        <div class="patients-page__row-actions" role="group">
                                            <a
                                                class="patients-page__action-btn"
                                                href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $patient['encrypted_id']]) }}"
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
                                                wire:click="editPatientComingSoon(@js($patient['encrypted_id']))"
                                                aria-label="Edit"
                                            >
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M12 20h9"/>
                                                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                                </svg>
                                            </button>
                                            <button
                                                type="button"
                                                class="patients-page__action-btn patients-page__action-btn--trash"
                                                wire:click="openDeleteModal(@js($patient['encrypted_id']), @js($patient['name']))"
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
                                    <td colspan="6">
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
                    @forelse ($patients as $patient)
                        @php
                            $statusKey = strtolower($patient['status'] ?? '');
                            $statusVariant = $statusKey === 'active' ? 'success' : 'neutral';
                        @endphp
                        <article class="patients-mobile-cards__item">
                            <header class="patients-mobile-cards__head">
                                <span class="patients-page__avatar" aria-hidden="true">{{ $patient['initials'] }}</span>
                                <div class="patients-mobile-cards__meta">
                                    <a
                                        href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $patient['encrypted_id']]) }}"
                                        class="patients-page__name-link patients-mobile-cards__name"
                                    >
                                        {{ $patient['name'] }}
                                    </a>
                                    <p class="patients-page__name-sub">{{ $patient['file_no'] }}</p>
                                </div>
                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                                    {{ $patient['status'] }}
                                </span>
                            </header>
                            <footer class="patients-mobile-cards__footer">
                                <a
                                    href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $patient['encrypted_id']]) }}"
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
                                    wire:click="editPatientComingSoon(@js($patient['encrypted_id']))"
                                    aria-label="Edit"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M12 20h9"/>
                                        <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                    </svg>
                                </button>
                                @if ($statusKey === 'active')
                                    <button
                                        type="button"
                                        class="patients-page__action-btn patients-page__action-btn--danger"
                                        wire:click="disableAccountComingSoon(@js($patient['encrypted_id']))"
                                    >
                                        Disable
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        class="patients-page__action-btn"
                                        wire:click="enableAccountComingSoon(@js($patient['encrypted_id']))"
                                    >
                                        Enable
                                    </button>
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

        <template x-teleport="body">
            <div x-show="addPanelOpen" x-cloak class="patients-add-panel">
                <div class="patients-add-panel__overlay" x-on:click="$wire.closeAddPatient(); addPanelOpen = false"></div>
                <div
                    class="patients-add-panel__sheet"
                    x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="transform translate-x-full"
                    x-transition:enter-end="transform translate-x-0"
                    x-transition:leave="transition ease-in duration-150"
                    x-transition:leave-start="transform translate-x-0"
                    x-transition:leave-end="transform translate-x-full"
                >
                    <div class="patients-add-panel__header">
                        <div>
                            <h2 class="patients-add-panel__title">Add patient</h2>
                            <p class="patients-add-panel__subtitle">Fill in at least 2 fields to search. Assign a therapist optionally.</p>
                        </div>
                        <button type="button" class="patients-add-panel__close" x-on:click="$wire.closeAddPatient(); addPanelOpen = false" aria-label="Close">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="patients-add-panel__body">
                        <div class="tm-section">
                            <p class="tm-section__title">Patient information</p>
                            <div class="tm-grid">
                                <div class="tm-field tm-field--full">
                                    <label for="admin-ap-phone" class="tm-label">Phone number <span class="tm-hint">(optional)</span></label>
                                    <input
                                        id="admin-ap-phone"
                                        type="tel"
                                        wire:model="addPhone"
                                        placeholder="+961... or leave blank to search by name"
                                        class="tm-input @error('addPhone') is-invalid @enderror"
                                        @disabled($addExistingSelected)
                                    />
                                    @error('addPhone')<span class="tm-error">{{ $message }}</span>@enderror
                                </div>
                                <div class="tm-field">
                                    <label for="admin-ap-first" class="tm-label">First name</label>
                                    <input id="admin-ap-first" type="text" wire:model="addFirstName" class="tm-input @error('addFirstName') is-invalid @enderror" @disabled($addExistingSelected) />
                                    @error('addFirstName')<span class="tm-error">{{ $message }}</span>@enderror
                                </div>
                                <div class="tm-field">
                                    <label for="admin-ap-last" class="tm-label">Last name</label>
                                    <input id="admin-ap-last" type="text" wire:model="addLastName" class="tm-input @error('addLastName') is-invalid @enderror" @disabled($addExistingSelected) />
                                    @error('addLastName')<span class="tm-error">{{ $message }}</span>@enderror
                                </div>
                                <div class="tm-field tm-field--full">
                                    <label for="admin-ap-middle" class="tm-label">Middle name <span class="tm-hint">(optional)</span></label>
                                    <input id="admin-ap-middle" type="text" wire:model="addMiddleName" class="tm-input" @disabled($addExistingSelected) />
                                </div>
                                <div class="tm-field">
                                    <label for="admin-ap-dob" class="tm-label">Date of birth</label>
                                    <input id="admin-ap-dob" type="date" wire:model="addDob" max="{{ now()->subDay()->toDateString() }}" class="tm-input @error('addDob') is-invalid @enderror" @disabled($addExistingSelected) />
                                    @error('addDob')<span class="tm-error">{{ $message }}</span>@enderror
                                </div>
                                <div class="tm-field">
                                    <label for="admin-ap-gender" class="tm-label">Gender</label>
                                    <select id="admin-ap-gender" wire:model="addGender" class="tm-input @error('addGender') is-invalid @enderror" @disabled($addExistingSelected)>
                                        <option value="">— Select —</option>
                                        <option value="male">Male</option>
                                        <option value="female">Female</option>
                                    </select>
                                    @error('addGender')<span class="tm-error">{{ $message }}</span>@enderror
                                </div>
                                <div class="tm-field tm-field--full">
                                    <label for="admin-ap-email" class="tm-label">Email <span class="tm-hint">(optional)</span></label>
                                    <input id="admin-ap-email" type="email" wire:model="addEmail" class="tm-input @error('addEmail') is-invalid @enderror" @disabled($addExistingSelected) />
                                    @error('addEmail')<span class="tm-error">{{ $message }}</span>@enderror
                                </div>
                            </div>
                        </div>

                        @if ($addSearchState === 'idle')
                            <div class="patients-add-panel__actions">
                                <button type="button" class="tm-btn tm-btn--primary" wire:click="searchForPatient">Search</button>
                            </div>
                        @endif

                        @if ($addSearchState === 'results' && count($addSearchResults) > 0)
                            <div class="tm-divider"></div>
                            <div class="tm-section">
                                <p class="tm-section__title">{{ count($addSearchResults) }} found — select the correct one</p>
                                <div class="patients-add-panel__results">
                                    @foreach ($addSearchResults as $result)
                                        <div class="patients-add-panel__result" wire:key="admin-add-result-{{ $result['user_id'] }}">
                                            <div class="patients-add-panel__result-meta">
                                                <span class="patients-add-panel__result-avatar">{{ $result['initials'] }}</span>
                                                <div>
                                                    <p class="patients-add-panel__result-name">{{ $result['full_name'] ?: '—' }}</p>
                                                    <p class="patients-add-panel__result-sub">
                                                        {{ $result['phone'] ?? '' }}
                                                        @if (! empty($result['dob']))
                                                            · {{ $result['dob'] }}
                                                        @endif
                                                    </p>
                                                </div>
                                            </div>
                                            <button type="button" class="tm-btn tm-btn--secondary" wire:click="selectExistingUser({{ $result['user_id'] }})">Select</button>
                                        </div>
                                    @endforeach
                                </div>
                                <button type="button" class="patients-add-panel__link-btn" wire:click="forceCreateFromSearch">No match found — create new patient</button>
                            </div>
                        @endif

                        @if ($addSearchState === 'notfound')
                            <div class="tm-divider"></div>
                            <p class="patients-add-panel__notfound">No match found — complete the form below to create a new patient.</p>
                        @endif

                        @if ($addSearchState !== 'idle')
                            <div class="tm-divider"></div>
                            <div class="tm-section">
                                <p class="tm-section__title">Assign to therapist <span class="tm-hint">(optional)</span></p>
                                <div class="patients-add-panel__therapist-search">
                                    <input
                                        type="search"
                                        wire:model.live.debounce.300ms="addTherapistSearch"
                                        placeholder="Search therapist by name, phone or email..."
                                        class="tm-input"
                                    />
                                    @if (count($addTherapistSuggestions) > 0)
                                        <ul class="patients-add-panel__suggestions">
                                            @foreach ($addTherapistSuggestions as $suggestion)
                                                <li>
                                                    <button
                                                        type="button"
                                                        wire:click="selectAddTherapist({{ $suggestion['profile_id'] }}, @js($suggestion['name']))"
                                                    >
                                                        {{ $suggestion['name'] }}
                                                        @if (! empty($suggestion['type']))
                                                            <span>{{ $suggestion['type'] }}</span>
                                                        @endif
                                                    </button>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            </div>

                            <div class="patients-add-panel__footer">
                                <button type="button" class="tm-btn tm-btn--cancel" x-on:click="$wire.closeAddPatient(); addPanelOpen = false">Cancel</button>
                                <button type="button" class="tm-btn tm-btn--primary" wire:click="createPatient" wire:loading.attr="disabled">Create patient</button>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </template>
    </div>
</x-filament::page>
