@php
    // Cache-bust on every CSS save so a stale browser cache can't render
    // the old class names against the new markup (which is what produced
    // the giant-SVG layout the first time this page was opened).
    $patientsCssVer = @filemtime(public_path('css/filament/Admin/Pages/patients.css')) ?: time();
    $adminDashCssVer = @filemtime(public_path('css/filament/Admin/Pages/admin-dashboard.css')) ?: time();
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}?v={{ $adminDashCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/patients.css') }}?v={{ $patientsCssVer }}" rel="stylesheet">

    <div
        class="admin-page-shell"
        x-data="{
            // Keeps the row-checkbox state in sync with the Livewire array
            // (Alpine + Livewire share one source of truth here; we read
            // through $wire to avoid double-bookkeeping).
            isSelected(id) { return ($wire.selectedIds || []).includes(id) },
            toggleSelected(id, checked) {
                const ids = Array.from($wire.selectedIds || []);
                const idx = ids.indexOf(id);
                if (checked && idx === -1) ids.push(id);
                if (! checked && idx !== -1) ids.splice(idx, 1);
                $wire.set('selectedIds', ids);
            },
        }"
    >
        <div class="admin-page-shell__card patients-page">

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

                <div class="patients-page__filter patients-page__filter--narrow">
                    <label class="patients-page__label" for="filter-status">Status</label>
                    <select id="filter-status" class="patients-page__select" wire:model.live="status">
                        <option value="">All statuses</option>
                        <option value="active">Active</option>
                        <option value="disabled">Disabled</option>
                    </select>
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
                                            <details class="patients-page__menu">
                                                <summary class="patients-page__action-btn" aria-label="More actions">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <circle cx="5" cy="12" r="1.4"/>
                                                        <circle cx="12" cy="12" r="1.4"/>
                                                        <circle cx="19" cy="12" r="1.4"/>
                                                    </svg>
                                                </summary>
                                                <div class="patients-page__menu-panel" role="menu">
                                                    <a
                                                        class="patients-page__menu-item"
                                                        href="{{ \App\Filament\Admin\Pages\PatientDetail::getUrl(['patient' => $patient['encrypted_id']]) }}"
                                                    >
                                                        View profile
                                                    </a>
                                                    @if (! empty($patient['therapist_encrypted_id']))
                                                        <a
                                                            class="patients-page__menu-item"
                                                            href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => $patient['therapist_encrypted_id']]) }}"
                                                        >
                                                            View therapist
                                                        </a>
                                                    @endif
                                                    <button
                                                        type="button"
                                                        class="patients-page__menu-item"
                                                        wire:click="viewActivityLogComingSoon(@js($patient['encrypted_id']))"
                                                    >
                                                        Activity log
                                                    </button>
                                                    <hr class="patients-page__menu-sep" />
                                                    @if ($statusKey === 'active')
                                                        <button
                                                            type="button"
                                                            class="patients-page__menu-item"
                                                            wire:click="disableAccountComingSoon(@js($patient['encrypted_id']))"
                                                        >
                                                            Disable account
                                                        </button>
                                                    @else
                                                        <button
                                                            type="button"
                                                            class="patients-page__menu-item"
                                                            wire:click="enableAccountComingSoon(@js($patient['encrypted_id']))"
                                                        >
                                                            Enable account
                                                        </button>
                                                    @endif
                                                    <hr class="patients-page__menu-sep" />
                                                    <button
                                                        type="button"
                                                        class="patients-page__menu-item patients-page__menu-item--danger"
                                                        wire:click="removePatientComingSoon(@js($patient['encrypted_id']))"
                                                    >
                                                        Remove patient
                                                    </button>
                                                </div>
                                            </details>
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
    </div>
</x-filament::page>
