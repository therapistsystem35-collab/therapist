<x-filament::page>
    <link
        href="{{ asset('css/filament/Physio/Pages/patients.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/patients.css')) }}"
        rel="stylesheet"
    >

    <div class="physio-patients-layout patients-page fi-not-prose">
        {{--
            Top bar: status pills + table filter search + Add Patient button.

            Three completely separate controls. The pills and the table
            filter share the same `$search` / `$statusFilter` component
            state and only filter THIS therapist's patients. The Add
            Patient button opens a dedicated Livewire-controlled modal
            (defined at the bottom of this template) and never touches
            the table filter.
        --}}
        <div style="display:flex; align-items:center; gap:10px; margin-bottom:20px;">
            <div style="display:flex; gap:6px; flex-shrink:0;">
                <button
                    type="button"
                    wire:click="$set('statusFilter', null)"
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
            <div style="flex:1; position:relative;">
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

            {{-- Opens the dedicated Add Patient search modal below. --}}
            <button
                type="button"
                wire:click="openAddModal"
                style="font-size:13px; font-weight:500; padding:8px 18px; border-radius:8px;
                       background:#1d4ed8; color:#ffffff; border:none; cursor:pointer;
                       white-space:nowrap; flex-shrink:0;"
            >
                + Add Patient
            </button>
        </div>

        <div class="physio-patients-table-card">
            <div class="physio-patients-table-scroll">
                <table class="physio-patients-table">
                    <thead>
                        <tr>
                            <th class="physio-patients-col physio-patients-col--nb" scope="col">NB</th>
                            <th class="physio-patients-col physio-patients-col--name" scope="col">Name</th>
                            <th class="physio-patients-col physio-patients-col--phone" scope="col">Phone</th>
                            <th class="physio-patients-col physio-patients-col--email" scope="col">Email</th>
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
                                <td class="physio-patients-col physio-patients-col--email">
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
                <div class="physio-patients-pagination" style="display:flex; align-items:center; justify-content:space-between; padding:12px 16px; border-top:1px solid #f3f4f6;">
                    <span style="font-size:12px; color:#9ca3af;">
                        Showing {{ number_format($from) }}–{{ number_format($to) }}
                        of {{ number_format($this->totalCount) }}
                        {{ $this->totalCount === 1 ? 'patient' : 'patients' }}
                        <span style="color:#d1d5db; margin:0 4px;">·</span>
                        Page {{ number_format($this->currentPage) }} of {{ number_format($this->totalPages) }}
                    </span>

                    <div style="display:flex; gap:8px; align-items:center;">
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

            Visibility is owned exclusively by $showAddModal on the
            Livewire component — no Alpine x-show, no JS toggling, no
            wire:click.outside to close. The result-card branches
            (results / toomany / notfound) and the matching action
            buttons are all keyed off $searchState. The results branch
            renders a scrollable list of up to 20 cards; each card
            carries its own already_mine flag so the same template
            handles both "add me" and "already yours" states without a
            separate state value.
        --}}
        @if ($showAddModal)
            <div
                style="position:fixed; inset:0; z-index:50; display:flex; align-items:center;
                       justify-content:center; background:rgba(0,0,0,0.4);"
                wire:click.self="closeAddModal"
            >
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="add-patient-modal-title"
                    style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px;
                           padding:28px 32px; width:100%; max-width:480px;
                           max-height:90vh; overflow-y:auto;"
                >
                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:6px;">
                        <h3 id="add-patient-modal-title" style="font-size:16px; font-weight:600; color:#111827; margin:0;">Add patient</h3>
                        <button
                            type="button"
                            wire:click="closeAddModal"
                            aria-label="Close"
                            style="background:none; border:none; cursor:pointer; color:#9ca3af; font-size:18px; line-height:1; padding:0;"
                        >
                            &times;
                        </button>
                    </div>
                    <p style="font-size:13px; color:#9ca3af; margin:0 0 20px;">
                        Fill in at least 2 fields to search.
                        If no match is found, the entered data will be used to create a new patient.
                    </p>

                    <div style="margin-bottom:12px;">
                        <label for="add-phone" style="font-size:10px; font-weight:600; text-transform:uppercase; color:#9ca3af; letter-spacing:.06em; display:block; margin-bottom:4px;">
                            Phone number <span style="font-weight:400; text-transform:none; color:#9ca3af;">(optional)</span>
                        </label>
                        <input
                            id="add-phone"
                            type="tel"
                            wire:model="addForm_phone"
                            placeholder="+961... or leave blank to search by name"
                            autocomplete="off"
                            style="width:100%; padding:8px 12px; font-size:13px;
                                   border:1px solid {{ $errors->has('addForm_phone') ? '#ef4444' : '#e5e7eb' }};
                                   border-radius:8px; color:#111827; background:#ffffff; outline:none;"
                            onfocus="this.style.borderColor='#3b82f6'"
                            onblur="this.style.borderColor='{{ $errors->has('addForm_phone') ? '#ef4444' : '#e5e7eb' }}'"
                        >
                        @error('addForm_phone')
                            <p style="font-size:11px; color:#ef4444; margin:3px 0 0;">{{ $message }}</p>
                        @enderror
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:12px;">
                        <div>
                            <label for="add-first-name" style="font-size:10px; font-weight:600; text-transform:uppercase; color:#9ca3af; letter-spacing:.06em; display:block; margin-bottom:4px;">
                                First name
                            </label>
                            <input
                                id="add-first-name"
                                type="text"
                                wire:model="addForm_firstName"
                                placeholder="First name"
                                autocomplete="off"
                                style="width:100%; padding:8px 12px; font-size:13px;
                                       border:1px solid {{ $errors->has('addForm_firstName') ? '#ef4444' : '#e5e7eb' }};
                                       border-radius:8px; color:#111827; background:#ffffff; outline:none;"
                                onfocus="this.style.borderColor='#3b82f6'"
                                onblur="this.style.borderColor='{{ $errors->has('addForm_firstName') ? '#ef4444' : '#e5e7eb' }}'"
                            >
                            @error('addForm_firstName')
                                <p style="font-size:11px; color:#ef4444; margin:3px 0 0;">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="add-last-name" style="font-size:10px; font-weight:600; text-transform:uppercase; color:#9ca3af; letter-spacing:.06em; display:block; margin-bottom:4px;">
                                Last name
                            </label>
                            <input
                                id="add-last-name"
                                type="text"
                                wire:model="addForm_lastName"
                                placeholder="Last name"
                                autocomplete="off"
                                style="width:100%; padding:8px 12px; font-size:13px;
                                       border:1px solid {{ $errors->has('addForm_lastName') ? '#ef4444' : '#e5e7eb' }};
                                       border-radius:8px; color:#111827; background:#ffffff; outline:none;"
                                onfocus="this.style.borderColor='#3b82f6'"
                                onblur="this.style.borderColor='{{ $errors->has('addForm_lastName') ? '#ef4444' : '#e5e7eb' }}'"
                            >
                            @error('addForm_lastName')
                                <p style="font-size:11px; color:#ef4444; margin:3px 0 0;">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div style="margin-bottom:12px;">
                        <label for="add-middle-name" style="font-size:10px; font-weight:600; text-transform:uppercase; color:#9ca3af; letter-spacing:.06em; display:block; margin-bottom:4px;">
                            Middle name <span style="font-weight:400; text-transform:none;">(optional)</span>
                        </label>
                        <input
                            id="add-middle-name"
                            type="text"
                            wire:model="addForm_middleName"
                            placeholder="Middle name"
                            autocomplete="off"
                            style="width:100%; padding:8px 12px; font-size:13px;
                                   border:1px solid {{ $errors->has('addForm_middleName') ? '#ef4444' : '#e5e7eb' }};
                                   border-radius:8px; color:#111827; background:#ffffff; outline:none;"
                            onfocus="this.style.borderColor='#3b82f6'"
                            onblur="this.style.borderColor='{{ $errors->has('addForm_middleName') ? '#ef4444' : '#e5e7eb' }}'"
                        >
                        @error('addForm_middleName')
                            <p style="font-size:11px; color:#ef4444; margin:3px 0 0;">{{ $message }}</p>
                        @enderror
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:12px;">
                        <div>
                            <label for="add-dob" style="font-size:10px; font-weight:600; text-transform:uppercase; color:#9ca3af; letter-spacing:.06em; display:block; margin-bottom:4px;">
                                Date of birth
                            </label>
                            <input
                                id="add-dob"
                                type="date"
                                wire:model="addForm_dob"
                                max="{{ now()->subDay()->toDateString() }}"
                                style="width:100%; padding:8px 12px; font-size:13px;
                                       border:1px solid {{ $errors->has('addForm_dob') ? '#ef4444' : '#e5e7eb' }};
                                       border-radius:8px; color:#111827; background:#ffffff; outline:none;"
                                onfocus="this.style.borderColor='#3b82f6'"
                                onblur="this.style.borderColor='{{ $errors->has('addForm_dob') ? '#ef4444' : '#e5e7eb' }}'"
                            >
                            @error('addForm_dob')
                                <p style="font-size:11px; color:#ef4444; margin:3px 0 0;">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="add-gender" style="font-size:10px; font-weight:600; text-transform:uppercase; color:#9ca3af; letter-spacing:.06em; display:block; margin-bottom:4px;">
                                Gender
                            </label>
                            <select
                                id="add-gender"
                                wire:model="addForm_gender"
                                style="width:100%; padding:8px 12px; font-size:13px;
                                       border:1px solid {{ $errors->has('addForm_gender') ? '#ef4444' : '#e5e7eb' }};
                                       border-radius:8px; color:#111827; background:#ffffff; outline:none;"
                            >
                                <option value="">— Select —</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                            </select>
                            @error('addForm_gender')
                                <p style="font-size:11px; color:#ef4444; margin:3px 0 0;">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div style="margin-bottom:20px;">
                        <label for="add-email" style="font-size:10px; font-weight:600; text-transform:uppercase; color:#9ca3af; letter-spacing:.06em; display:block; margin-bottom:4px;">
                            Email <span style="font-weight:400; text-transform:none;">(optional)</span>
                        </label>
                        <input
                            id="add-email"
                            type="email"
                            wire:model="addForm_email"
                            placeholder="email@example.com"
                            autocomplete="off"
                            style="width:100%; padding:8px 12px; font-size:13px;
                                   border:1px solid {{ $errors->has('addForm_email') ? '#ef4444' : '#e5e7eb' }};
                                   border-radius:8px; color:#111827; background:#ffffff; outline:none;"
                            onfocus="this.style.borderColor='#3b82f6'"
                            onblur="this.style.borderColor='{{ $errors->has('addForm_email') ? '#ef4444' : '#e5e7eb' }}'"
                        >
                        @error('addForm_email')
                            <p style="font-size:11px; color:#ef4444; margin:3px 0 0;">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- State 1: idle → primary action is the Search button. --}}
                    @if ($searchState === 'idle')
                        <button
                            type="button"
                            wire:click="searchPatient"
                            wire:loading.attr="disabled"
                            wire:target="searchPatient"
                            style="width:100%; padding:9px; font-size:13px; font-weight:500;
                                   border:none; border-radius:8px; background:#1d4ed8;
                                   color:#ffffff; cursor:pointer;"
                        >
                            <span wire:loading.remove wire:target="searchPatient">Search</span>
                            <span wire:loading wire:target="searchPatient">Searching…</span>
                        </button>
                    @endif

                    {{--
                        State 2: 1–20 candidate matches. Each card is
                        either "Add" (not yet linked to this therapist)
                        or "Your patient" (already linked) — the
                        already_mine flag is precomputed inside
                        searchPatient() so the same template covers
                        both cases without two states.

                        The list itself is fixed-height + scrollable so
                        the modal does NOT grow vertically when 20
                        results come back. A 320px viewport shows ~5
                        cards before scrolling, which keeps the action
                        buttons (Search again, etc.) on screen without
                        the therapist having to scroll past the entire
                        list to reach them.
                    --}}
                    @if ($searchState === 'results' && count($searchResults) > 0)
                        <div style="margin-bottom:12px;">
                            <p style="font-size:12px; color:#6b7280; margin-bottom:8px;">
                                {{ count($searchResults) }}
                                {{ count($searchResults) === 1 ? 'patient' : 'patients' }}
                                found — select the correct one:
                            </p>

                            <div style="max-height:320px; overflow-y:auto; display:flex;
                                        flex-direction:column; gap:8px; padding-right:4px;">
                                @foreach ($searchResults as $result)
                                    <div
                                        wire:key="add-patient-result-{{ $result['encrypted_user_id'] }}"
                                        style="border:1px solid {{ $result['already_mine'] ? '#bbf7d0' : '#e5e7eb' }};
                                               border-radius:8px; padding:10px 12px;
                                               background:{{ $result['already_mine'] ? '#f0fdf4' : '#ffffff' }};
                                               display:flex; align-items:center;
                                               justify-content:space-between; gap:12px;"
                                    >
                                        <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                                            <div style="width:34px; height:34px; border-radius:50%; flex-shrink:0;
                                                        background:{{ $result['already_mine'] ? '#dcfce7' : '#dbeafe' }};
                                                        color:{{ $result['already_mine'] ? '#166534' : '#1e40af' }};
                                                        font-size:11px; font-weight:600;
                                                        display:flex; align-items:center; justify-content:center;">
                                                {{ $result['initials'] !== '' ? $result['initials'] : '?' }}
                                            </div>
                                            <div style="min-width:0;">
                                                <div style="font-size:13px; font-weight:500; color:#111827;
                                                            white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                                    {{ $result['full_name'] !== '' ? $result['full_name'] : '—' }}
                                                </div>
                                                <div style="font-size:11px; color:#6b7280; margin-top:1px;">
                                                    @if (! empty($result['phone']))
                                                        {{ $result['phone'] }}
                                                    @endif
                                                    @if (! empty($result['dob']))
                                                        @if (! empty($result['phone'])) · @endif
                                                        {{ $result['dob'] }}
                                                    @endif
                                                    @if (! empty($result['email']))
                                                        @if (! empty($result['phone']) || ! empty($result['dob'])) · @endif
                                                        {{ $result['email'] }}
                                                    @endif
                                                </div>
                                            </div>
                                        </div>

                                        @if ($result['already_mine'])
                                            <span style="font-size:11px; font-weight:500; color:#16a34a;
                                                         white-space:nowrap; flex-shrink:0;">
                                                ✓ Your patient
                                            </span>
                                        @else
                                            <button
                                                type="button"
                                                wire:click="addExistingPatient('{{ $result['encrypted_user_id'] }}')"
                                                wire:loading.attr="disabled"
                                                wire:target="addExistingPatient"
                                                style="font-size:11px; font-weight:500; padding:5px 12px;
                                                       border:none; border-radius:6px; background:#1d4ed8;
                                                       color:#ffffff; cursor:pointer; white-space:nowrap;
                                                       flex-shrink:0;"
                                            >
                                                Add
                                            </button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <button
                            type="button"
                            wire:click="$set('searchState', 'idle')"
                            style="width:100%; padding:8px; font-size:12px; font-weight:500;
                                   border:1px solid #e5e7eb; border-radius:8px; background:#ffffff;
                                   color:#6b7280; cursor:pointer;"
                        >
                            Search again
                        </button>
                    @endif

                    {{--
                        State 2b: > 20 matches. Showing a truncated
                        subset would risk hiding the row the therapist
                        is actually looking for, so the UI refuses to
                        guess and asks for a narrower query instead.
                    --}}
                    @if ($searchState === 'toomany')
                        <div style="background:#fffbeb; border:1px solid #fde68a; border-radius:8px;
                                    padding:12px 14px; margin-bottom:12px; text-align:center;">
                            <p style="font-size:13px; color:#92400e; font-weight:500; margin:0 0 4px;">
                                Too many results
                            </p>
                            <p style="font-size:12px; color:#b45309; margin:0;">
                                More than 20 patients match. Add a date of birth, email,
                                or more of the name to narrow the search.
                            </p>
                        </div>
                        <button
                            type="button"
                            wire:click="$set('searchState', 'idle')"
                            style="width:100%; padding:8px; font-size:12px; font-weight:500;
                                   border:1px solid #e5e7eb; border-radius:8px; background:#ffffff;
                                   color:#6b7280; cursor:pointer;"
                        >
                            Search again
                        </button>
                    @endif

                    {{-- State 3: not found → offer to create with the entered data. --}}
                    @if ($searchState === 'notfound')
                        <div style="text-align:center; padding:8px 0 14px;">
                            <p style="font-size:13px; color:#9ca3af; margin:0 0 14px;">
                                No patient found with this information.
                            </p>
                            <button
                                type="button"
                                wire:click="createNewPatient"
                                wire:loading.attr="disabled"
                                wire:target="createNewPatient"
                                style="width:100%; padding:9px; font-size:13px; font-weight:500;
                                       border:none; border-radius:8px; background:#1d4ed8;
                                       color:#ffffff; cursor:pointer;"
                            >
                                <span wire:loading.remove wire:target="createNewPatient">Create new patient with this info</span>
                                <span wire:loading wire:target="createNewPatient">Creating…</span>
                            </button>
                        </div>
                        <button
                            type="button"
                            wire:click="$set('searchState', 'idle')"
                            style="width:100%; padding:8px; font-size:12px; font-weight:500;
                                   border:1px solid #e5e7eb; border-radius:8px; background:#ffffff;
                                   color:#6b7280; cursor:pointer; margin-top:6px;"
                        >
                            Search again
                        </button>
                    @endif
                </div>
            </div>
        @endif
    </div>

    <script src="{{ asset('js/filament/filament/patients.js') }}?v={{ filemtime(public_path('js/filament/filament/patients.js')) }}"></script>
</x-filament::page>
