<x-filament::page>
    @include('filament.physio.partials.modal-draft-js')
    @include('filament.physio.patients._responsive-utils')
    @push('styles')
        <link
            href="{{ asset('css/filament/Physio/Pages/patients.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/patients.css')) }}"
            rel="stylesheet"
        >
    @endpush

    @script
    <script>
    (() => {
        const addPatientFields = @js([
            'addForm_phone',
            'addForm_firstName',
            'addForm_lastName',
            'addForm_middleName',
            'addForm_dob',
            'addForm_gender',
            'addForm_email',
            'addForm_hasGuardian',
            'addForm_isClinicPatient',
            'addForm_isPrivatePatient',
            'addForm_guardianFirstName',
            'addForm_guardianLastName',
            'addForm_guardianPhone',
            'addForm_guardianRelationship',
        ]);

        window.physioPatientsListPage = () => ({
            createModalOpen: false,
            patientSearchSubmitting: false,
            patientCreateSubmitting: false,
            patientStateSubmitting: false,
            addExistingPatientSubmitting: false,
            forceCreateStateSubmitting: false,
            createPatientDirectlySubmitting: false,
            init() {
                Object.assign(this, window.theralinkModalDraftMixin({
                    prefix: 'addPatient',
                    key: 'modal-add-patient:global',
                    fields: addPatientFields,
                    alpineShow: 'createModalOpen',
                    wireResetMethod: 'resetAddModal',
                    isSubmitting: (c) => (
                        c.patientSearchSubmitting
                        || c.patientCreateSubmitting
                        || c.createPatientDirectlySubmitting
                        || c.addExistingPatientSubmitting
                        || c.forceCreateStateSubmitting
                        || c.patientStateSubmitting
                    ),
                    snapshotExtra: (wire) => ({
                        searchState: wire.searchState,
                        searchResults: wire.searchResults,
                        tooManyResults: wire.tooManyResults,
                    }),
                    applyExtra: (wire, draft) => {
                        if (Object.prototype.hasOwnProperty.call(draft, 'searchState')) {
                            wire.set('searchState', draft.searchState, false);
                        }
                        if (Object.prototype.hasOwnProperty.call(draft, 'searchResults')) {
                            wire.set('searchResults', draft.searchResults, false);
                        }
                        if (Object.prototype.hasOwnProperty.call(draft, 'tooManyResults')) {
                            wire.set('tooManyResults', draft.tooManyResults, false);
                        }
                    },
                    onCancel: (wire, component) => {
                        component.clearPatientModalBusyState();
                    },
                }));
            },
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
                    isClinicPatient: checked('ap-is-clinic-patient'),
                    isPrivatePatient: checked('ap-is-private-patient'),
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
            openAddPatientModal() {
                this.createModalOpen = true;
                this.addPatientDraftPrepareOpen($wire, async (hasDraft) => {
                    if (! hasDraft) {
                        await $wire.resetAddModal();
                    }
                });
            },
            filterApplySubmitting: false,
            filterClearSubmitting: false,
            submitApplyFilters() {
                return window.tlRunFilterApply(this, () => $wire.applyFilters(
                    document.getElementById('patient-filter')?.value ?? '',
                    document.getElementById('physio-patient-case-status-filter')?.value ?? '',
                    document.getElementById('physio-patient-account-status-filter')?.value ?? '',
                    document.getElementById('physio-patient-practice-type-filter')?.value ?? '',
                ));
            },
            submitClearFilters() {
                return window.tlRunFilterClear(this, () => $wire.clearFilters());
            },
        });
    })();
    </script>
    @endscript

    <div
        x-data="window.physioPatientsListPage ? physioPatientsListPage() : {
            createModalOpen: false,
            patientSearchSubmitting: false,
            patientCreateSubmitting: false,
            patientStateSubmitting: false,
            addExistingPatientSubmitting: false,
            forceCreateStateSubmitting: false,
            createPatientDirectlySubmitting: false,
        }"
        x-on:close-add-patient-modal.window="createModalOpen = false; clearPatientModalBusyState(); typeof addPatientDraftHandleSaved === 'function' && addPatientDraftHandleSaved($wire)"
        x-effect="window.theralinkBodyScrollLock?.syncOwner('patients-list', createModalOpen)"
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
                    x-on:click="openAddPatientModal()"
                >
                    <x-physio.icon name="plus" class="physio-patients-btn__icon" aria-hidden="true" />
                    <span>Add patient</span>
                </button>
            </div>
        </header>

        @php
            $activeFilterCount = collect([$caseStatusFilter, $accountStatusFilter, $practiceTypeFilter])->filter(fn ($value) => $value !== 'all' && $value !== '')->count();
            $filtersActive = strlen(trim($search)) >= 2
                || ($caseStatusFilter !== 'all' && $caseStatusFilter !== '')
                || ($accountStatusFilter !== 'all' && $accountStatusFilter !== '')
                || ($practiceTypeFilter !== 'all' && $practiceTypeFilter !== '');
        @endphp
        {{--
            Filter toolbar: search + case/account status selects + Apply/Clear.
            Deferred apply — drafts live-sync; Apply commits to URL-tracked state.
        --}}
        <section class="physio-patients-toolbar" aria-label="Patient search and filters" x-data="{ filtersOpen: false }" :class="{ 'patient-filters-open': filtersOpen }">
            <div
                class="physio-patients-filterbar"
                wire:key="physio-patients-filter-bar-{{ $caseStatusFilter }}-{{ $accountStatusFilter }}-{{ $practiceTypeFilter }}-{{ $search }}"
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
                        placeholder="Name, phone, or email…"
                        aria-label="Search patients"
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

                <button type="button" class="patient-mobile-filter-toggle" :aria-expanded="filtersOpen" aria-controls="patient-case-filter-group patient-portal-filter-group patient-practice-filter-group" x-on:click="filtersOpen = !filtersOpen">
                    <x-filament::icon icon="heroicon-o-adjustments-horizontal" class="size-4" aria-hidden="true" />
                    Filters @if ($activeFilterCount > 0)<span>({{ $activeFilterCount }})</span>@endif
                </button>

                <div id="patient-case-filter-group" class="physio-patients-filterbar__select-wrap">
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

                <div id="patient-portal-filter-group" class="physio-patients-filterbar__select-wrap">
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

                <div id="patient-practice-filter-group" class="physio-patients-filterbar__select-wrap">
                    <label class="physio-patients-filterbar__label" for="physio-patient-practice-type-filter">Practice type</label>
                    <select
                        id="physio-patient-practice-type-filter"
                        class="physio-patients-filterbar__select"
                        wire:model.live="draftPracticeTypeFilter"
                    >
                        <option value="all">All</option>
                        <option value="clinic">Clinic</option>
                        <option value="private">Private</option>
                        <option value="both">Both</option>
                    </select>
                </div>

                <div class="physio-patients-filterbar__actions">
                    <span class="physio-patients-filterbar__label physio-patients-filterbar__label--spacer" aria-hidden="true">&nbsp;</span>
                    <div class="physio-patients-filterbar__action-buttons">
                        <button
                            type="button"
                            class="physio-patients-filterbar__btn physio-patients-filterbar__btn--secondary-blue"
                            x-on:click="submitApplyFilters()"
                            x-bind:disabled="filterApplySubmitting"
                            wire:loading.attr="disabled"
                            wire:target="applyFilters,clearFilters"
                        >
                            Apply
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

            <div class="physio-patients-table-meta" aria-label="Caseload summary">
                <span class="physio-patients-table-meta__item">
                    <span class="physio-patients-table-meta__label">Patients</span>
                    <span class="physio-patients-table-meta__value">{{ number_format($this->caseloadCount) }}</span>
                </span>
                <span class="physio-patients-table-meta__sep" aria-hidden="true">·</span>
                <span class="physio-patients-table-meta__item">
                    <span class="physio-patients-table-meta__label">Open cases</span>
                    <span class="physio-patients-table-meta__value physio-patients-table-meta__value--open">{{ number_format($this->openCaseCount) }}</span>
                </span>
                <span class="physio-patients-table-meta__sep" aria-hidden="true">·</span>
                <span class="physio-patients-table-meta__item">
                    <span class="physio-patients-table-meta__label">Closed cases</span>
                    <span class="physio-patients-table-meta__value physio-patients-table-meta__value--closed">{{ number_format($this->closedCaseCount) }}</span>
                </span>
                @if ($filtersActive)
                    <span class="physio-patients-table-meta__sep" aria-hidden="true">·</span>
                    <span class="physio-patients-table-meta__item">
                        <span class="physio-patients-table-meta__label">Showing</span>
                        <span class="physio-patients-table-meta__value">{{ number_format($this->totalCount) }}</span>
                    </span>
                @endif
            </div>

            {{-- Desktop / tablet table — hidden on mobile.
                 The toggle lives on the <table> itself (per the patients-section
                 responsive contract): putting `hidden md:block` on the wrapper
                 forces a `display:block` on the wrapper at md+, which fights with
                 the natural <table> display and broke the visibility swap before.
                 The wrapper now only owns horizontal-scroll behaviour. --}}
            <div class="physio-patients-table-scroll">
                <table class="physio-patients-table hidden lg:table w-full">
                    <thead>
                        <tr>
                            <th class="physio-patients-col physio-patients-col--nb" scope="col">NB</th>
                            <th class="physio-patients-col physio-patients-col--name" scope="col">Name</th>
                            <th class="physio-patients-col physio-patients-col--phone" scope="col">Phone</th>
                            <th class="physio-patients-col physio-patients-col--email hidden xl:table-cell" scope="col">Email</th>
                            <th class="physio-patients-col physio-patients-col--portal" scope="col">Portal</th>
                            <th class="physio-patients-col physio-patients-col--case" scope="col">Case</th>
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
                                role="link"
                                tabindex="0"
                                data-profile-url="{{ $profileUrl }}"
                                aria-label="View details for {{ $listName }}"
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
                                    <span class="physio-patients-phone-cell">@phoneDisplay($patient->phone)</span>
                                </td>
                                <td class="physio-patients-col physio-patients-col--email hidden xl:table-cell">
                                    @if ($hasEmail)
                                        <span class="physio-patients-email-text">{{ $patientEmail }}</span>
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
                            </tr>
                        @empty
                            <tr class="physio-patients-empty-row">
                                <td class="physio-patients-empty-cell" colspan="6">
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
            <div class="physio-patients-mobile-list block lg:hidden">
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
                    <div wire:key="patient-card-{{ $patient->id }}" class="patient-mobile-card flex flex-col">
                        <div class="flex items-start gap-3">
                            <span class="flex-shrink-0 w-10 h-10 rounded-full bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-400 flex items-center justify-center text-sm font-semibold" aria-hidden="true">{{ $initialsM }}</span>
                            <div class="flex-1 min-w-0">
                                <a href="{{ $profileUrlM }}" class="patient-mobile-card__name">{{ $listNameM }}</a>
                                <p class="patient-mobile-card__phone">@phoneDisplay($patient->phone)</p>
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
                        <p class="patient-mobile-next-visit">
                            @if ($patient->next_appointment_at)
                                Next visit: {{ \Illuminate\Support\Carbon::parse($patient->next_appointment_at)->format('M j, g:i A') }}
                            @else
                                No upcoming appointment
                            @endif
                        </p>
                        <a href="{{ $profileUrlM }}" class="patient-mobile-card__cta">
                            Open patient record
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
                wire:key="physio-patients-pagination-{{ $caseStatusFilter }}-{{ $accountStatusFilter }}-{{ $practiceTypeFilter }}-{{ md5($search) }}-{{ $this->currentPage }}-{{ $this->cursor ?? 'start' }}"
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
