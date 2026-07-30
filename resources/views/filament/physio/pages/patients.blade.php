<x-filament::page>
    @include('filament.physio.patients._responsive-utils')
    @push('styles')
        <link
            href="{{ asset('css/filament/Physio/Pages/patients.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/patients.css')) }}"
            rel="stylesheet"
        >
    @endpush

    <div
        x-data="{
            createModalOpen: false,
            patientSearchSubmitting: false,
            patientCreateSubmitting: false,
            patientStateSubmitting: false,
            addExistingPatientSubmitting: false,
            forceCreateStateSubmitting: false,
            createPatientDirectlySubmitting: false,
            runWire(flag, callback) {
                return window.tlRunWire(this, flag, callback);
            },
            collectAddPatientFormPayload() {
                const value = (id) => {
                    const element = document.getElementById(id);

                    return element ? String(element.value ?? '') : '';
                };

                const checked = (id) => document.getElementById(id)?.checked ?? false;

                const phoneValue = (id) => {
                    // Combine country dial + local via Alpine state (not only the
                    // hidden input — Livewire morph can wipe input.value).
                    if (typeof window.theralinkReadPhoneE164 === 'function') {
                        return window.theralinkReadPhoneE164(id);
                    }

                    const input = document.getElementById(id);

                    if (!input) {
                        return '';
                    }

                    const clean = String(
                        input.dataset?.lebanonPhoneE164 || input.value || '',
                    ).replace(/[\s\-()]/g, '');
                    const digits = clean.replace(/\D/g, '');

                    if (digits.length < 7) {
                        return '';
                    }

                    return clean.charAt(0) === '+' ? clean : `+${digits}`;
                };

                return {
                    phone: phoneValue('ap-phone'),
                    firstName: value('ap-first-name'),
                    lastName: value('ap-last-name'),
                    middleName: value('ap-middle-name'),
                    dob: value('ap-dob'),
                    gender: value('ap-gender'),
                    email: value('ap-email'),
                    hasGuardian: checked('ap-has-guardian'),
                    guardianFirstName: value('ap-guardian-first-name'),
                    guardianLastName: value('ap-guardian-last-name'),
                    guardianPhone: phoneValue('ap-guardian-phone'),
                    guardianRelationship: value('ap-guardian-relationship'),
                };
            },
            submitPatientSearch() {
                return this.runWire(
                    'patientSearchSubmitting',
                    () => $wire.searchPatient(this.collectAddPatientFormPayload()),
                );
            },
            submitCreatePatient() {
                return this.runWire(
                    'patientCreateSubmitting',
                    () => $wire.createNewPatient(this.collectAddPatientFormPayload()),
                );
            },
            submitCreatePatientDirectly() {
                return this.runWire(
                    'createPatientDirectlySubmitting',
                    () => $wire.createPatientDirectly(this.collectAddPatientFormPayload()),
                );
            },
            resetPatientSearchState() {
                return this.runWire('patientStateSubmitting', () => $wire.set('searchState', 'idle'));
            },
            clearPatientModalBusyState() {
                this.patientSearchSubmitting = false;
                this.patientCreateSubmitting = false;
                this.patientStateSubmitting = false;
                this.addExistingPatientSubmitting = false;
                this.forceCreateStateSubmitting = false;
                this.createPatientDirectlySubmitting = false;
            },
            filterApplySubmitting: false,
            filterClearSubmitting: false,
            submitApplyFilters() {
                return window.tlRunFilterApply(this, () => $wire.applyFilters(
                    document.getElementById('patient-filter')?.value ?? '',
                    document.getElementById('physio-patient-case-status-filter')?.value ?? '',
                    document.getElementById('physio-patient-account-status-filter')?.value ?? '',
                ));
            },
            submitClearFilters() {
                return window.tlRunFilterClear(this, () => $wire.clearFilters());
            },
        }"
        x-on:close-add-patient-modal.window="createModalOpen = false; clearPatientModalBusyState()"
        x-effect="document.body.style.overflow = createModalOpen ? 'hidden' : ''"
    >
    <div class="physio-patients-layout patients-page fi-not-prose">
        <header class="patients-page__header physio-patients-header">
            <div class="physio-patients-header__row">
                <div class="patients-page__header-text">
                    <h1 class="patients-page__heading">Patients</h1>
                    <p class="patients-page__subheading">Search, filter, and access patient records quickly.</p>
                </div>
                <button
                    type="button"
                    class="physio-patients-btn physio-patients-btn--primary"
                    x-on:click="createModalOpen = true"
                >
                    <x-physio.icon name="plus" class="physio-patients-btn__icon" aria-hidden="true" />
                    <span>Add patient</span>
                </button>
            </div>
        </header>

        <section class="physio-patients-stats" aria-labelledby="physio-patients-stats-heading">
            <h2 id="physio-patients-stats-heading" class="physio-patients-stats__heading">Caseload overview</h2>
            <div class="physio-patients-stats__grid">
                <article class="physio-patients-stat">
                    <div class="physio-patients-stat__head">
                        <p class="physio-patients-stat__label">Total patients</p>
                        <span class="physio-patients-stat__icon" aria-hidden="true">
                            <x-ui.icon name="users" class="size-4" />
                        </span>
                    </div>
                    <p class="physio-patients-stat__value">{{ number_format($this->caseloadCount) }}</p>
                    <p class="physio-patients-stat__meta">Your full caseload</p>
                </article>

                <article class="physio-patients-stat physio-patients-stat--open">
                    <div class="physio-patients-stat__head">
                        <p class="physio-patients-stat__label">Open cases</p>
                        <span class="physio-patients-stat__icon physio-patients-stat__icon--success" aria-hidden="true">
                            <x-ui.icon name="check-circle" class="size-4" />
                        </span>
                    </div>
                    <p class="physio-patients-stat__value physio-patients-stat__value--open">{{ number_format($this->openCaseCount) }}</p>
                    <p class="physio-patients-stat__meta">Active or on hold</p>
                </article>

                <article class="physio-patients-stat physio-patients-stat--closed">
                    <div class="physio-patients-stat__head">
                        <p class="physio-patients-stat__label">Closed cases</p>
                        <span class="physio-patients-stat__icon physio-patients-stat__icon--muted" aria-hidden="true">
                            <x-ui.icon name="user-x" class="size-4" />
                        </span>
                    </div>
                    <p class="physio-patients-stat__value physio-patients-stat__value--closed">{{ number_format($this->closedCaseCount) }}</p>
                    <p class="physio-patients-stat__meta">No open injuries</p>
                </article>
            </div>
        </section>

        @php
            $filtersActive = strlen(trim($search)) >= 2
                || ($caseStatusFilter !== 'all' && $caseStatusFilter !== '')
                || ($accountStatusFilter !== 'all' && $accountStatusFilter !== '');
        @endphp
        {{--
            Filter toolbar: search + case/account status selects + Apply/Clear.
            Deferred apply — drafts live-sync; Apply commits to URL-tracked state.
        --}}
        <section class="physio-patients-toolbar" aria-label="Patient search and filters">
            <div
                class="physio-patients-filterbar"
                wire:key="physio-patients-filter-bar-{{ $caseStatusFilter }}-{{ $accountStatusFilter }}-{{ $search }}"
            >
                <div class="physio-patients-filterbar__search">
                    <svg
                        class="physio-patients-filterbar__search-icon"
                        width="14"
                        height="14"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                        focusable="false"
                    >
                        <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input
                        type="search"
                        id="patient-filter"
                        wire:model.live.debounce.300ms="draftSearch"
                        placeholder="Filter by name, phone, or email…"
                        autocomplete="off"
                        class="physio-patients-filterbar__input"
                        x-on:keydown.enter.prevent="submitApplyFilters()"
                        aria-describedby="patient-filter-hint"
                    >
                    @if (strlen(trim($draftSearch)) === 1)
                        <p id="patient-filter-hint" class="physio-patients-filterbar__hint">
                            Type at least 2 characters to filter
                        </p>
                    @endif
                </div>

                <div class="physio-patients-filterbar__select-wrap">
                    <label class="physio-patients-filterbar__label" for="physio-patient-case-status-filter">Case status</label>
                    <select
                        id="physio-patient-case-status-filter"
                        class="physio-patients-filterbar__select"
                        wire:model.live="draftCaseStatusFilter"
                    >
                        <option value="all">All cases</option>
                        <option value="open">Open</option>
                        <option value="closed">Closed</option>
                    </select>
                </div>

                <div class="physio-patients-filterbar__select-wrap">
                    <label class="physio-patients-filterbar__label" for="physio-patient-account-status-filter">Portal status</label>
                    <select
                        id="physio-patient-account-status-filter"
                        class="physio-patients-filterbar__select"
                        wire:model.live="draftAccountStatusFilter"
                    >
                        <option value="all">All portals</option>
                        <option value="active">Active</option>
                        <option value="not_activated">Not activated</option>
                    </select>
                </div>

                <div class="physio-patients-filterbar__actions">
                    <span class="physio-patients-filterbar__label physio-patients-filterbar__label--spacer" aria-hidden="true">&nbsp;</span>
                    <div class="physio-patients-filterbar__action-buttons">
                        <button
                            type="button"
                            class="physio-patients-filterbar__btn physio-patients-filterbar__btn--primary"
                            x-on:click="submitApplyFilters()"
                            x-bind:disabled="filterApplySubmitting"
                            wire:loading.attr="disabled"
                            wire:target="applyFilters,clearFilters"
                        >
                            Apply filters
                        </button>
                        <button
                            type="button"
                            class="physio-patients-filterbar__btn physio-patients-filterbar__btn--secondary"
                            x-on:click="submitClearFilters()"
                            x-bind:disabled="filterClearSubmitting"
                            wire:loading.attr="disabled"
                            wire:target="applyFilters,clearFilters"
                        >
                            Clear
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <div class="physio-patients-table-card tl-loading-table-anchor">
            <x-loading.table-overlay target="applyFilters,clearFilters,prevPage,previousPage,nextPage" />

            {{-- Desktop / tablet table — hidden on mobile.
                 The toggle lives on the <table> itself (per the patients-section
                 responsive contract): putting `hidden md:block` on the wrapper
                 forces a `display:block` on the wrapper at md+, which fights with
                 the natural <table> display and broke the visibility swap before.
                 The wrapper now only owns horizontal-scroll behaviour. --}}
            <div class="physio-patients-table-scroll">
                <table class="physio-patients-table hidden md:table w-full">
                    <thead>
                        <tr>
                            <th class="physio-patients-col physio-patients-col--nb" scope="col">NB</th>
                            <th class="physio-patients-col physio-patients-col--name" scope="col">Name</th>
                            <th class="physio-patients-col physio-patients-col--phone" scope="col">Phone</th>
                            <th class="physio-patients-col physio-patients-col--email hidden xl:table-cell" scope="col">Email</th>
                            <th class="physio-patients-col physio-patients-col--portal" scope="col">Portal</th>
                            <th class="physio-patients-col physio-patients-col--case" scope="col">Case</th>
                            <th class="physio-patients-col physio-patients-col--actions" scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="physio-patients-table__body">
                        @forelse ($this->patients as $patient)
                            @php
                                $patientUser = $patient->user;
                                $nameParts = [$patientUser?->first_name];
                                if ($patientUser?->middle_name !== null && trim((string) $patientUser?->middle_name) !== '') {
                                    $nameParts[] = $patientUser->middle_name;
                                }
                                $nameParts[] = $patientUser?->last_name;
                                $listName = trim(implode(' ', array_filter($nameParts)));
                                $fn = trim((string) $patientUser?->first_name);
                                $ln = trim((string) $patientUser?->last_name);
                                $fi = $fn !== '' ? mb_strtoupper(mb_substr($fn, 0, 1)) : '';
                                $li = $ln !== '' ? mb_strtoupper(mb_substr($ln, 0, 1)) : '';
                                $initials = $fi.$li;
                                if ($initials === '') {
                                    $initials = '?';
                                }
                                $patientEmail = $patientUser?->email;
                                $hasEmail = $patientEmail !== null && trim((string) $patientEmail) !== '';
                                $profileUrl = \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(['patient_id' => \App\Core\Support\EncryptedId::encode((int) $patient->id)], panel: 'physio');
                                $hasOpenCase = (bool) ($patient->has_open_case ?? false);
                                $portalStatus = $this->portalStatusBadges[(int) $patient->id]
                                    ?? \App\Domains\PatientPortal\Enums\TherapistPortalStatus::NotActivated;
                            @endphp
                            <tr
                                class="physio-patients-row patient-row"
                                wire:key="patient-row-{{ $patient->id }}"
                                tabindex="0"
                                data-profile-url="{{ $profileUrl }}"
                            >
                                {{-- Continuous row numbering across pages: page 1 → 1–20,
                                     page 2 → 21–40, etc. $this->offset is computed by the
                                     Livewire component from $currentPage and PER_PAGE so
                                     the page-size constant has a single source of truth. --}}
                                <td class="physio-patients-col physio-patients-col--nb">
                                    <span class="physio-patients-nb">{{ $this->offset + $loop->iteration }}</span>
                                </td>
                                <td class="physio-patients-col physio-patients-col--name">
                                    <div class="physio-patients-name-cell">
                                        <span class="physio-patients-avatar" aria-hidden="true">{{ $initials }}</span>
                                        <span class="physio-patients-name-text">{{ $listName }}</span>
                                    </div>
                                </td>
                                <td class="physio-patients-col physio-patients-col--phone">
                                    <span class="physio-patients-phone-cell">
                                        <svg class="physio-patients-inline-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                            <rect x="7" y="3" width="10" height="18" rx="2" ry="2"/>
                                            <path d="M10 18h4"/>
                                        </svg>
                                        <span>@phoneDisplay($patient->phone)</span>
                                    </span>
                                </td>
                                <td class="physio-patients-col physio-patients-col--email hidden xl:table-cell">
                                    @if ($hasEmail)
                                        <span class="physio-patients-email-cell">
                                            <svg class="physio-patients-inline-icon physio-patients-inline-icon--muted" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                                            </svg>
                                            <span class="physio-patients-email-text">{{ $patientEmail }}</span>
                                        </span>
                                    @else
                                        <span class="physio-patients-email-empty">—</span>
                                    @endif
                                </td>
                                <td class="physio-patients-col physio-patients-col--portal">
                                    <span class="physio-patients-status-badge physio-patients-status-badge--account-{{ $portalStatus->badgeVariant() }}" title="Portal status">
                                        {{ $portalStatus->label() }}
                                    </span>
                                </td>
                                <td class="physio-patients-col physio-patients-col--case">
                                    <span class="physio-patients-status-badge physio-patients-status-badge--case-{{ $hasOpenCase ? 'open' : 'closed' }}" title="Case status">
                                        {{ $hasOpenCase ? 'Open' : 'Closed' }}
                                    </span>
                                </td>
                                <td class="physio-patients-col physio-patients-col--actions">
                                    <a
                                        href="{{ $profileUrl }}"
                                        class="physio-patients-action-btn row-action"
                                    >
                                        View details
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr class="physio-patients-empty-row">
                                <td class="physio-patients-empty-cell" colspan="7">
                                    <div class="physio-patients-empty">
                                        <svg class="physio-patients-empty__icon" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                        </svg>
                                        <p class="physio-patients-empty__title">
                                            @if ($filtersActive)
                                                No patients match the current filters.
                                            @else
                                                No patients yet.
                                            @endif
                                        </p>
                                        <p class="physio-patients-empty__sub">
                                            @if ($filtersActive)
                                                Try clearing the search or filters.
                                            @else
                                                Click + Add Patient to register your first patient.
                                            @endif
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Mobile patient card list — replaces the table below md breakpoint.
                 Same data, swipe-friendly stacked cards with 44px+ touch targets. --}}
            <div class="block md:hidden divide-y divide-gray-100">
                @forelse ($this->patients as $patient)
                    @php
                        $patientUserM = $patient->user;
                        $namePartsM = [$patientUserM?->first_name];
                        if ($patientUserM?->middle_name !== null && trim((string) $patientUserM?->middle_name) !== '') {
                            $namePartsM[] = $patientUserM->middle_name;
                        }
                        $namePartsM[] = $patientUserM?->last_name;
                        $listNameM = trim(implode(' ', array_filter($namePartsM)));
                        $fnM = trim((string) $patientUserM?->first_name);
                        $lnM = trim((string) $patientUserM?->last_name);
                        $fiM = $fnM !== '' ? mb_strtoupper(mb_substr($fnM, 0, 1)) : '';
                        $liM = $lnM !== '' ? mb_strtoupper(mb_substr($lnM, 0, 1)) : '';
                        $initialsM = $fiM.$liM === '' ? '?' : $fiM.$liM;
                        $profileUrlM = \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(['patient_id' => \App\Core\Support\EncryptedId::encode((int) $patient->id)], panel: 'physio');
                        $hasOpenCaseM = (bool) ($patient->has_open_case ?? false);
                        $portalStatusM = $this->portalStatusBadges[(int) $patient->id]
                            ?? \App\Domains\PatientPortal\Enums\TherapistPortalStatus::NotActivated;
                    @endphp
                    <div wire:key="patient-card-{{ $patient->id }}" class="p-4 flex flex-col gap-3">
                        <div class="flex items-start gap-3">
                            <span class="flex-shrink-0 w-10 h-10 rounded-full bg-blue-50 text-blue-700 flex items-center justify-center text-sm font-semibold" aria-hidden="true">{{ $initialsM }}</span>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-gray-900 truncate">{{ $listNameM }}</p>
                                <p class="text-xs text-gray-500 mt-0.5 truncate">@phoneDisplay($patient->phone)</p>
                            </div>
                            <div class="physio-patients-status-badges flex-shrink-0">
                                <div class="physio-patients-status-item">
                                    <span class="physio-patients-status-micro-label">Portal</span>
                                    <span class="physio-patients-status-badge physio-patients-status-badge--account-{{ $portalStatusM->badgeVariant() }}" title="Portal status">
                                        {{ $portalStatusM->label() }}
                                    </span>
                                </div>
                                <div class="physio-patients-status-item">
                                    <span class="physio-patients-status-micro-label">Case</span>
                                    <span class="physio-patients-status-badge physio-patients-status-badge--case-{{ $hasOpenCaseM ? 'open' : 'closed' }}" title="Case status">
                                        {{ $hasOpenCaseM ? 'Open' : 'Closed' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <a href="{{ $profileUrlM }}" class="w-full text-center inline-flex items-center justify-center min-h-[44px] text-sm font-medium text-blue-700 border border-blue-200 rounded-lg bg-white hover:bg-blue-50 transition-colors">
                            View details
                        </a>
                    </div>
                @empty
                    <div class="p-6 text-center">
                        <p class="text-sm font-medium text-gray-500">
                            @if ($filtersActive)
                                No patients match the current filters.
                            @else
                                No patients yet.
                            @endif
                        </p>
                        <p class="text-xs text-gray-400 mt-1">
                            @if ($filtersActive)
                                Try clearing the search or filters.
                            @else
                                Click + Add Patient to register your first patient.
                            @endif
                        </p>
                    </div>
                @endforelse
            </div>

            <x-ui.pagination-footer
                wire:key="physio-patients-pagination-{{ $caseStatusFilter }}-{{ $accountStatusFilter }}-{{ md5($search) }}-{{ $this->currentPage }}-{{ $this->cursor ?? 'start' }}"
                :total="$this->totalCount"
                :per-page="20"
                :current-page="$this->currentPage"
                :has-more="$this->patients->hasMorePages()"
                :has-prev="$this->patients->previousCursor() !== null"
                :next-cursor="$this->patients->nextCursor()?->encode() ?? ''"
                :prev-cursor="$this->patients->previousCursor()?->encode() ?? ''"
                on-next="nextPage"
                on-prev="prevPage"
                label="patients"
            />
        </div>

        {{--
            Add Patient modal.

            Renders via the shared <x-form-modal> component (see
            `resources/views/components/form-modal.blade.php` and
            `public/css/filament/form-modal.css`) which provides the
            centred-overlay shell, focus trap, backdrop dismiss, and
            Escape handling. Visibility is owned by the Alpine
            `createModalOpen` flag on the wrapper above; the partial
            consumes it via `alpine-show="createModalOpen"`. The
            Livewire component still owns form state and the search
            state machine; the partial wires its inputs to the
            existing addForm_* properties unchanged.
        --}}
        @include('filament.physio.pages.partials.add-patient-modal')
    </div>
    </div>

    <script data-navigate-once src="{{ asset('js/filament/filament/patients.js') }}?v={{ filemtime(public_path('js/filament/filament/patients.js')) }}"></script>
</x-filament::page>
