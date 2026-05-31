<x-filament::page>
    @include('filament.physio.patients._responsive-utils')
    <link
        href="{{ asset('css/filament/Physio/Pages/patients.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/patients.css')) }}"
        rel="stylesheet"
    >
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">
    {{-- Tabler icon webfont powers the `<i class="ti ti-…">` icons in
         the stat cards above the patient table. Same CDN reference and
         pinned version used on the patient profile page. --}}
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css"
    >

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
                $wire.set('searchState', 'idle').finally(() => { this.patientStateSubmitting = false; });
            },
            clearPatientModalBusyState() {
                this.patientSearchSubmitting = false;
                this.patientCreateSubmitting = false;
                this.patientStateSubmitting = false;
                this.addExistingPatientSubmitting = false;
                this.forceCreateStateSubmitting = false;
                this.createPatientDirectlySubmitting = false;
            },
        }"
        x-on:close-add-patient-modal.window="createModalOpen = false; clearPatientModalBusyState()"
        x-effect="document.body.style.overflow = createModalOpen ? 'hidden' : ''"
    >
    <div class="physio-patients-layout patients-page fi-not-prose">
        {{--
            Stat cards — overview of the therapist's caseload. Sits
            above the filter bar so the totals stay visible regardless
            of the current All/Active/Inactive pill or search term.

            Counts come from computed properties on PatientsList:
              - $totalCount    → getTotalCountProperty (already used by
                                 the pagination footer; honours the
                                 active table filters)
              - $activeCount   → getActiveCountProperty (cached via
                                 PatientRepository::countActiveForTherapist)
              - $inactiveCount → getInactiveCountProperty (cached via
                                 PatientRepository::countInactiveForTherapist)

            The grid switches from 1 column on mobile to 3 columns at
            md+ via the `.stat-cards-grid` class declared in the
            shared `_responsive-utils.blade.php` partial above. Card
            internals use plain inline styles — they don't need
            breakpoints.
        --}}
        <div class="stat-cards-grid">
            <div style="background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:20px 24px; display:flex; align-items:flex-start; justify-content:space-between;">
                <div>
                    <div style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.06em;">Total Patients</div>
                    <div style="font-size:28px; font-weight:600; color:#111827; margin-top:4px;">{{ number_format($this->totalCount) }}</div>
                </div>
                <i class="ti ti-users" style="font-size:20px; color:#6b7280;" aria-hidden="true"></i>
            </div>

            <div style="background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:20px 24px; display:flex; align-items:flex-start; justify-content:space-between;">
                <div>
                    <div style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.06em;">Active Patients</div>
                    <div style="font-size:28px; font-weight:600; color:#15803d; margin-top:4px;">{{ number_format($this->activeCount) }}</div>
                </div>
                <i class="ti ti-user-check" style="font-size:20px; color:#16a34a;" aria-hidden="true"></i>
            </div>

            <div style="background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:20px 24px; display:flex; align-items:flex-start; justify-content:space-between;">
                <div>
                    <div style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.06em;">Inactive Patients</div>
                    <div style="font-size:28px; font-weight:600; color:#6b7280; margin-top:4px;">{{ number_format($this->inactiveCount) }}</div>
                </div>
                <i class="ti ti-user-off" style="font-size:20px; color:#9ca3af;" aria-hidden="true"></i>
            </div>
        </div>

        {{--
            Top bar: status pills + table filter search + Add Patient button.

            Three completely separate controls. The pills and the table
            filter share the same `$search` / `$statusFilter` component
            state and only filter THIS therapist's patients. The Add
            Patient button opens the modal partial included at the
            bottom of this template (Alpine-owned visibility) and
            never touches the table filter.
        --}}
        <div class="flex! flex-col md:flex-row items-stretch! md:items-center! flex-wrap md:flex-nowrap" style="display:flex; align-items:center; gap:10px; margin-bottom:20px;">
            <div class="flex-shrink-0 overflow-x-auto md:overflow-visible whitespace-nowrap" style="display:flex; gap:6px; flex-shrink:0;">
                <button
                    type="button"
                    wire:click="$set('statusFilter', null)"
                    wire:loading.attr="disabled"
                    wire:target="statusFilter"
                    class="min-h-[44px] md:min-h-0"
                    style="font-size:12px; font-weight:500; padding:6px 16px; border-radius:99px;
                           border:1.5px solid {{ is_null($statusFilter) ? '#2563eb' : '#e5e7eb' }};
                           background:{{ is_null($statusFilter) ? '#2563eb' : '#ffffff' }};
                           color:{{ is_null($statusFilter) ? '#ffffff' : '#6b7280' }};
                           cursor:pointer; transition:background-color .15s ease, border-color .15s ease, color .15s ease;"
                >
                    All
                </button>
                <button
                    type="button"
                    wire:click="$set('statusFilter', 'active')"
                    wire:loading.attr="disabled"
                    wire:target="statusFilter"
                    class="min-h-[44px] md:min-h-0"
                    style="font-size:12px; font-weight:500; padding:6px 16px; border-radius:99px;
                           border:1.5px solid {{ $statusFilter === 'active' ? '#16a34a' : '#e5e7eb' }};
                           background:{{ $statusFilter === 'active' ? '#16a34a' : '#ffffff' }};
                           color:{{ $statusFilter === 'active' ? '#ffffff' : '#6b7280' }};
                           cursor:pointer; transition:background-color .15s ease, border-color .15s ease, color .15s ease;"
                >
                    Active
                </button>
                <button
                    type="button"
                    wire:click="$set('statusFilter', 'inactive')"
                    wire:loading.attr="disabled"
                    wire:target="statusFilter"
                    class="min-h-[44px] md:min-h-0"
                    style="font-size:12px; font-weight:500; padding:6px 16px; border-radius:99px;
                           border:1.5px solid {{ $statusFilter === 'inactive' ? '#4b5563' : '#e5e7eb' }};
                           background:{{ $statusFilter === 'inactive' ? '#4b5563' : '#ffffff' }};
                           color:{{ $statusFilter === 'inactive' ? '#ffffff' : '#6b7280' }};
                           cursor:pointer; transition:background-color .15s ease, border-color .15s ease, color .15s ease;"
                >
                    Inactive
                </button>
            </div>

            {{-- Table filter search — filters MY patients only. Debounced,
                 stays in the table, no dropdown, no system-wide search. --}}
            <div class="w-full md:flex-1" style="flex:1; position:relative;">
                <svg
                    style="position:absolute; left:11px; top:50%; transform:translateY(-50%); width:14px; height:14px; color:#9ca3af;"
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
                    type="text"
                    id="patient-filter"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Filter my patients by name, phone, or email..."
                    autocomplete="off"
                    style="width:100%; padding:8px 12px 8px 34px; font-size:13px;
                           border:1px solid #e5e7eb; border-radius:8px; background:#ffffff;
                           color:#111827; outline:none;"
                    onfocus="this.style.borderColor='#3b82f6'"
                    onblur="this.style.borderColor='#e5e7eb'"
                >
            </div>

            {{--
                Opens the dedicated Add Patient search modal below.
                Visibility is owned by Alpine (`createModalOpen`) so the
                button does not trigger a Livewire round-trip — the modal
                is always in the DOM and toggles instantly.
            --}}
            <button
                type="button"
                x-on:click="createModalOpen = true"
                class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
                style="font-size:13px; font-weight:500; padding:8px 18px; border-radius:8px;
                       background:#1d4ed8; color:#ffffff; border:none; cursor:pointer;
                       white-space:nowrap; flex-shrink:0;"
            >
                + Add Patient
            </button>
        </div>

        <div class="physio-patients-table-card tl-loading-table-anchor">
            <x-loading.table-overlay target="search,statusFilter,previousPage,nextPage" />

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
                            <th class="physio-patients-col physio-patients-col--status" scope="col">Status</th>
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
                                        <span>{{ $patient->phone }}</span>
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
                                <td class="physio-patients-col physio-patients-col--status">
                                    @if ($patient->is_active)
                                        <span style="background:#dcfce7; color:#166534; font-size:11px; font-weight:500; padding:2px 10px; border-radius:99px; letter-spacing:.04em; white-space:nowrap;">
                                            Active
                                        </span>
                                    @else
                                        <span style="background:#f3f4f6; color:#6b7280; font-size:11px; font-weight:500; padding:2px 10px; border-radius:99px; letter-spacing:.04em; white-space:nowrap;">
                                            Inactive
                                        </span>
                                    @endif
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
                                <td class="physio-patients-empty-cell" colspan="6">
                                    <div class="physio-patients-empty">
                                        <svg class="physio-patients-empty__icon" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                        </svg>
                                        <p class="physio-patients-empty__title">
                                            @if (strlen(trim($search)) >= 2 || $statusFilter !== null)
                                                No patients match the current filters.
                                            @else
                                                No patients yet.
                                            @endif
                                        </p>
                                        <p class="physio-patients-empty__sub">
                                            @if (strlen(trim($search)) >= 2 || $statusFilter !== null)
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
                    @endphp
                    <div wire:key="patient-card-{{ $patient->id }}" class="p-4 flex flex-col gap-3">
                        <div class="flex items-start gap-3">
                            <span class="flex-shrink-0 w-10 h-10 rounded-full bg-blue-50 text-blue-700 flex items-center justify-center text-sm font-semibold" aria-hidden="true">{{ $initialsM }}</span>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-gray-900 truncate">{{ $listNameM }}</p>
                                <p class="text-xs text-gray-500 mt-0.5 truncate">{{ $patient->phone }}</p>
                            </div>
                            @if ($patient->is_active)
                                <span class="flex-shrink-0 inline-block text-[11px] font-medium px-2.5 py-0.5 rounded-full bg-green-100 text-green-800 uppercase tracking-wider">Active</span>
                            @else
                                <span class="flex-shrink-0 inline-block text-[11px] font-medium px-2.5 py-0.5 rounded-full bg-gray-100 text-gray-500 uppercase tracking-wider">Inactive</span>
                            @endif
                        </div>
                        <a href="{{ $profileUrlM }}" class="w-full text-center inline-flex items-center justify-center min-h-[44px] text-sm font-medium text-blue-700 border border-blue-200 rounded-lg bg-white hover:bg-blue-50 transition-colors">
                            View details
                        </a>
                    </div>
                @empty
                    <div class="p-6 text-center">
                        <p class="text-sm font-medium text-gray-500">
                            @if (strlen(trim($search)) >= 2 || $statusFilter !== null)
                                No patients match the current filters.
                            @else
                                No patients yet.
                            @endif
                        </p>
                        <p class="text-xs text-gray-400 mt-1">
                            @if (strlen(trim($search)) >= 2 || $statusFilter !== null)
                                Try clearing the search or filters.
                            @else
                                Click + Add Patient to register your first patient.
                            @endif
                        </p>
                    </div>
                @endforelse
            </div>

            {{--
                Cursor pagination footer. CursorPaginator has NO concept of
                total rows or a current page number (the whole point — it
                trades that for O(log n) page seeks at any depth), so the
                footer composes its own "from–to of total" line from:
                  • $this->offset       — (currentPage - 1) * PER_PAGE
                  • $this->patients     — the current page of rows
                  • $this->totalCount   — separate COUNT(*) memoised for
                                          the render via getTotalCountProperty
                The footer renders whenever there is at least one matching
                row, even when there's only one page (so the user always
                sees "Showing 1–7 of 7 patients"). Prev/Next buttons render
                independently based on the cursors actually available.

                Buttons use wire:click — NOT href + wire:navigate. An <a>
                with $patients->nextPageUrl() embedded the encoded cursor
                into a path Laravel resolves against the *current* request
                URL, which inside a Livewire update is already
                `/physio-dashboard/patients`. Result: a doubled path
                (`/physio-dashboard/physio-dashboard/patients?cursor=...`)
                and a 404. The wire:click handlers update the component's
                $cursor property in place; no URL is ever generated and
                no navigation is triggered.
            --}}
            @if ($this->totalCount > 0)
                @php
                    $from = $this->offset + 1;
                    $to = min($this->offset + $this->patients->count(), $this->totalCount);
                @endphp
                <div class="physio-patients-pagination flex! flex-col md:flex-row items-stretch! md:items-center! gap-3 md:gap-0" style="display:flex; align-items:center; justify-content:space-between; padding:12px 16px; border-top:1px solid #f3f4f6;">
                    <span class="text-center md:text-left" style="font-size:12px; color:#9ca3af;">
                        Showing {{ number_format($from) }}–{{ number_format($to) }}
                        of {{ number_format($this->totalCount) }}
                        {{ $this->totalCount === 1 ? 'patient' : 'patients' }}
                        <span style="color:#d1d5db; margin:0 4px;">·</span>
                        Page {{ number_format($this->currentPage) }} of {{ number_format($this->totalPages) }}
                    </span>

                    <div class="justify-center md:justify-end" style="display:flex; gap:8px; align-items:center;">
                        @if ($this->patients->previousCursor())
                            <button
                                type="button"
                                wire:click="previousPage('{{ $this->patients->previousCursor()->encode() }}')"
                                wire:loading.attr="disabled"
                                style="font-size:12px; font-weight:500; padding:6px 16px; border:1px solid #e5e7eb; border-radius:8px; color:#374151; background:#ffffff; cursor:pointer; transition:border-color .15s ease;"
                                onmouseover="this.style.borderColor='#d1d5db'"
                                onmouseout="this.style.borderColor='#e5e7eb'"
                            >
                                ← Previous
                            </button>
                        @endif

                        @if ($this->patients->nextCursor())
                            <button
                                type="button"
                                wire:click="nextPage('{{ $this->patients->nextCursor()->encode() }}')"
                                wire:loading.attr="disabled"
                                style="font-size:12px; font-weight:500; padding:6px 16px; border:1px solid #e5e7eb; border-radius:8px; color:#374151; background:#ffffff; cursor:pointer; transition:border-color .15s ease;"
                                onmouseover="this.style.borderColor='#d1d5db'"
                                onmouseout="this.style.borderColor='#e5e7eb'"
                            >
                                Next →
                            </button>
                        @endif
                    </div>
                </div>
            @endif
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

    <script src="{{ asset('js/filament/filament/patients.js') }}?v={{ filemtime(public_path('js/filament/filament/patients.js')) }}"></script>
</x-filament::page>
