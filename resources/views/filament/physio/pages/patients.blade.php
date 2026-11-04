<x-filament::page>
    @include('filament.physio.patients._responsive-utils')
    @include('filament.physio.patients._patients-list-recent')
    @push('styles')
        <link
            href="{{ asset('css/filament/Physio/Pages/patients.css') }}?v={{ md5_file(public_path('css/filament/Physio/Pages/patients.css')) }}"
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

        const addPatientDraftConfig = () => ({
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
        });

        window.physioPatientsListPage = () => ({
            createModalOpen: false,
            patientSearchSubmitting: false,
            patientCreateSubmitting: false,
            patientStateSubmitting: false,
            addExistingPatientSubmitting: false,
            forceCreateStateSubmitting: false,
            createPatientDirectlySubmitting: false,
            // Seed before mixin apply so draft banners never see undefined.
            addPatientDraftRestored: false,
            addPatientDraftNote: '',
            _addPatientDraftMixinReady: false,
            /**
             * modal-draft.js can still be loading on first wire:navigate.
             * Fallbacks keep open/close working; mixin replaces these when ready.
             */
            applyAddPatientDraftMixin() {
                if (this._addPatientDraftMixinReady) {
                    return true;
                }

                if (typeof window.theralinkModalDraftMixin !== 'function') {
                    return false;
                }

                Object.assign(this, window.theralinkModalDraftMixin(addPatientDraftConfig()));
                this._addPatientDraftMixinReady = true;

                return true;
            },
            addPatientDraftQueueSave() {},
            addPatientDraftHandleSaved() {
                this.addPatientDraftRestored = false;
                this.addPatientDraftNote = '';
            },
            addPatientDraftAccidentalClose() {
                this.createModalOpen = false;
                this.clearPatientModalBusyState();
            },
            addPatientDraftCancel(wire) {
                this.createModalOpen = false;
                this.clearPatientModalBusyState();
                this.addPatientDraftRestored = false;
                this.addPatientDraftNote = '';

                if (wire && typeof wire.resetAddModal === 'function') {
                    wire.resetAddModal();
                } else if (wire && typeof wire.call === 'function') {
                    wire.call('resetAddModal');
                }
            },
            async addPatientDraftPrepareOpen(wire, prepareWithoutDraft) {
                if (typeof prepareWithoutDraft === 'function') {
                    await prepareWithoutDraft(false);
                }
            },
            init() {
                this.applyAddPatientDraftMixin();
            },
            runWire(flag, callback) {
                return window.tlRunWire(this, flag, callback);
            },
            /**
             * Nested PhysioPatientModal owns Add Patient form state.
             */
            addPatientWire() {
                const el = document.querySelector('[data-physio-patient-modal] [wire\\:id]');
                if (!el || typeof Livewire === 'undefined') {
                    throw new Error('PhysioPatientModal Livewire component not found');
                }

                const component = Livewire.find(el.getAttribute('wire:id'));
                if (!component) {
                    throw new Error('PhysioPatientModal Livewire component not found');
                }

                return component;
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
                    () => this.addPatientWire().searchPatient(this.collectAddPatientFormPayload()),
                );
            },
            submitCreatePatient() {
                return this.runWire(
                    'patientCreateSubmitting',
                    () => this.addPatientWire().createNewPatient(this.collectAddPatientFormPayload()),
                );
            },
            submitCreatePatientDirectly() {
                return this.runWire(
                    'createPatientDirectlySubmitting',
                    () => this.addPatientWire().createPatientDirectly(this.collectAddPatientFormPayload()),
                );
            },
            resetPatientSearchState() {
                return this.runWire('patientStateSubmitting', () => this.addPatientWire().set('searchState', 'idle'));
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
                this.applyAddPatientDraftMixin();
                this.createModalOpen = true;
                const modalWire = this.addPatientWire();
                this.addPatientDraftPrepareOpen(modalWire, async (hasDraft) => {
                    if (! hasDraft) {
                        await modalWire.resetAddModal();
                    }
                });
                if (typeof Livewire !== 'undefined') {
                    Livewire.dispatch('open-add-patient');
                }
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
            addPatientDraftRestored: false,
            addPatientDraftNote: '',
            clearPatientModalBusyState() {
                this.patientSearchSubmitting = false;
                this.patientCreateSubmitting = false;
                this.patientStateSubmitting = false;
                this.addExistingPatientSubmitting = false;
                this.forceCreateStateSubmitting = false;
                this.createPatientDirectlySubmitting = false;
            },
            addPatientDraftAccidentalClose() { this.createModalOpen = false; this.clearPatientModalBusyState(); },
            addPatientDraftCancel() { this.createModalOpen = false; this.clearPatientModalBusyState(); },
            addPatientDraftHandleSaved() {},
            addPatientDraftQueueSave() {},
            openAddPatientModal() { this.createModalOpen = true; },
        }"
        x-on:close-add-patient-modal.window="createModalOpen = false; clearPatientModalBusyState(); typeof addPatientDraftHandleSaved === 'function' && addPatientDraftHandleSaved(typeof addPatientWire === 'function' ? addPatientWire() : null)"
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
            $pinSortActive = $this->filtersAreDefault();
            $pinnedCount = $this->pinnedCount;
            $portalStatusBadges = $this->portalStatusBadges;
            $listItems = $this->patients->getCollection();
            $pinnedItems = $pinSortActive
                ? $listItems->filter(static fn ($p) => (bool) $p->is_pinned)->values()
                : collect();
            $unpinnedItems = $pinSortActive
                ? $listItems->filter(static fn ($p) => ! (bool) $p->is_pinned)->values()
                : $listItems->values();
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
                <div
                    class="physio-patients-filterbar__search"
                    x-data="physioPatientsRecentSearch(@js(route('physio.api.recent-patients')))"
                    x-on:focusout="recentFocusOut($event)"
                >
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
                        x-ref="patientFilterInput"
                        x-on:focus="recentShow()"
                        x-on:click="recentOpen || recentShow()"
                        x-on:input="recentShow()"
                        x-on:keydown.arrow-down="recentMove(1, $event)"
                        x-on:keydown.arrow-up="recentMove(-1, $event)"
                        x-on:keydown.escape="recentEscape($event)"
                        x-on:keydown.enter.prevent="recentEnter() || submitApplyFilters()"
                        aria-describedby="patient-filter-hint"
                        aria-controls="physio-patients-recent-list"
                        :aria-expanded="recentVisible ? 'true' : 'false'"
                        :aria-activedescendant="recentVisible && recentActive >= 0 ? 'physio-patients-recent-' + recentActive : null"
                    >
                    <div class="physio-patients-recent" x-show="recentVisible" x-cloak wire:ignore>
                        <p class="physio-patients-recent__heading" id="physio-patients-recent-heading">Recent patients</p>
                        <ul
                            id="physio-patients-recent-list"
                            class="physio-patients-recent__list"
                            role="listbox"
                            aria-labelledby="physio-patients-recent-heading"
                        >
                            <template x-for="(patient, index) in recentPatients" :key="patient.id">
                                <li role="presentation">
                                    <a
                                        class="physio-patients-recent__row"
                                        :class="{ 'is-active': index === recentActive }"
                                        :id="'physio-patients-recent-' + index"
                                        :href="patient.url"
                                        role="option"
                                        :aria-selected="index === recentActive ? 'true' : 'false'"
                                        x-on:mouseenter="recentActive = index"
                                        x-on:mousedown.prevent
                                        x-on:click.prevent="recentOpenPatient(patient)"
                                    >
                                        <span class="physio-patients-recent__avatar" aria-hidden="true" x-text="patient.initials"></span>
                                        <span class="physio-patients-recent__text">
                                            <span class="physio-patients-recent__name" x-text="patient.name"></span>
                                            <span
                                                class="physio-patients-recent__file"
                                                x-show="patient.file_no"
                                                x-text="patient.file_no ? 'File ' + patient.file_no : ''"
                                            ></span>
                                        </span>
                                    </a>
                                </li>
                            </template>
                        </ul>
                    </div>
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
                            class="physio-patients-filterbar__btn physio-patients-filterbar__btn--white"
                            x-on:click="submitApplyFilters()"
                            x-bind:disabled="filterApplySubmitting"
                            wire:loading.attr="disabled"
                            wire:target="applyFilters,clearFilters"
                        >
                            Apply
                        </button>
                        <button
                            type="button"
                            class="physio-patients-filterbar__btn physio-patients-filterbar__btn--white"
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
                            <th class="physio-patients-col physio-patients-col--pin" scope="col">
                                <span class="sr-only">Pin</span>
                            </th>
                        </tr>
                    </thead>
                    @if ($listItems->isEmpty())
                        <tbody class="physio-patients-table__body">
                            <tr class="physio-patients-empty-row">
                                <td class="physio-patients-empty-cell" colspan="7">
                                    <x-ui.empty-state
                                        :title="$filtersActive ? 'No patients match the current filters.' : 'No patients yet.'"
                                        :description="$filtersActive ? 'Try clearing the search or filters.' : 'Click + Add Patient to register your first patient.'"
                                        icon="users"
                                        size="compact"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    @else
                        @if ($pinSortActive && $pinnedItems->isNotEmpty())
                            <tbody
                                class="physio-patients-table__body physio-patients-table__body--pinned"
                                data-pinned-sortable
                                x-init="window.theralinkBindPinnedPatientSortable?.($el, (ids) => { $wire.reorderPinned(ids) })"
                            >
                                @foreach ($pinnedItems as $patient)
                                    @include('filament.physio.patients.partials.patients-list-row', [
                                        'patient' => $patient,
                                        'rowNumber' => $this->offset + $loop->iteration,
                                        'pinSortActive' => $pinSortActive,
                                        'pinnedCount' => $pinnedCount,
                                        'portalStatusBadges' => $portalStatusBadges,
                                    ])
                                @endforeach
                            </tbody>
                        @endif
                        <tbody class="physio-patients-table__body">
                            @foreach ($unpinnedItems as $patient)
                                @include('filament.physio.patients.partials.patients-list-row', [
                                    'patient' => $patient,
                                    'rowNumber' => $this->offset + $pinnedItems->count() + $loop->iteration,
                                    'pinSortActive' => $pinSortActive,
                                    'pinnedCount' => $pinnedCount,
                                    'portalStatusBadges' => $portalStatusBadges,
                                ])
                            @endforeach
                        </tbody>
                    @endif
                </table>
            </div>

            {{-- Mobile patient card list — replaces the table below md breakpoint.
                 Same data, swipe-friendly stacked cards with 44px+ touch targets. --}}
            <div class="physio-patients-mobile-list block lg:hidden">
                @if ($listItems->isEmpty())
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
                @else
                    @if ($pinSortActive && $pinnedItems->isNotEmpty())
                        <div
                            class="physio-patients-mobile-list__pinned"
                            data-pinned-sortable
                            x-init="window.theralinkBindPinnedPatientSortable?.($el, (ids) => { $wire.reorderPinned(ids) })"
                        >
                            @foreach ($pinnedItems as $patient)
                                @include('filament.physio.patients.partials.patients-list-mobile-card', [
                                    'patient' => $patient,
                                    'pinSortActive' => $pinSortActive,
                                    'pinnedCount' => $pinnedCount,
                                    'portalStatusBadges' => $portalStatusBadges,
                                ])
                            @endforeach
                        </div>
                    @endif
                    @foreach ($unpinnedItems as $patient)
                        @include('filament.physio.patients.partials.patients-list-mobile-card', [
                            'patient' => $patient,
                            'pinSortActive' => $pinSortActive,
                            'pinnedCount' => $pinnedCount,
                            'portalStatusBadges' => $portalStatusBadges,
                        ])
                    @endforeach
                @endif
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
            Add Patient modal — nested PhysioPatientModal owns form state.
            Alpine `createModalOpen` on this page wrapper remains the visibility
            source of truth; open also Livewire.dispatch('open-add-patient').
        --}}
        <div data-physio-patient-modal>
            @livewire(\App\Filament\Physio\Livewire\PhysioPatientModal::class, key('physio-patient-modal'))
        </div>
    </div>
    </div>

    <script data-navigate-once src="{{ asset('js/filament/filament/patients.js') }}?v={{ filemtime(public_path('js/filament/filament/patients.js')) }}"></script>
    <script data-navigate-once src="{{ asset('js/filament/filament/patients-pin-sortable.js') }}?v={{ filemtime(public_path('js/filament/filament/patients-pin-sortable.js')) }}"></script>
</x-filament::page>
