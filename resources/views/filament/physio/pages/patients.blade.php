<x-filament::page>
    <link
        href="{{ asset('css/filament/Physio/Pages/patients.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/patients.css')) }}"
        rel="stylesheet"
    >

    <div class="physio-patients-layout patients-page fi-not-prose">
        <div class="physio-patients-toolbar">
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

            <div
                class="physio-patients-search physio-patients-search--dropdown"
                style="flex:1;"
                x-data
                x-on:click.outside="$wire.closeDropdown()"
            >
                <svg class="physio-patients-search__icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <input
                    type="text"
                    id="patient-search"
                    class="physio-patients-search__input"
                    placeholder="Search by name, phone, or email"
                    autocomplete="off"
                    wire:model.live.debounce.300ms="dropdownSearch"
                    wire:focus="openDropdown"
                >

                @if ($showDropdown)
                    <div class="physio-patients-dropdown" role="listbox">
                        @if (count($dropdownResults) === 0)
                            <div class="physio-patients-dropdown__empty">No patients found.</div>
                        @else
                            @foreach ($dropdownResults as $result)
                                @php
                                    $isMine = $result['is_my_patient'] && ! empty($result['encrypted_patient_id']);
                                    $clickAction = $isMine
                                        ? "goToPatient('".$result['encrypted_patient_id']."')"
                                        : "prefillFromUser('".$result['encrypted_user_id']."')";
                                @endphp
                                <button
                                    type="button"
                                    class="physio-patients-dropdown__item"
                                    wire:click="{{ $clickAction }}"
                                    role="option"
                                >
                                    <span class="physio-patients-dropdown__avatar" aria-hidden="true">{{ $result['initials'] !== '' ? $result['initials'] : '?' }}</span>

                                    <span class="physio-patients-dropdown__info">
                                        <span class="physio-patients-dropdown__name-row">
                                            <span class="physio-patients-dropdown__name">{{ $result['full_name'] !== '' ? $result['full_name'] : '—' }}</span>
                                            @if ($isMine)
                                                <span class="physio-patients-dropdown__badge physio-patients-dropdown__badge--mine">My patient</span>
                                            @else
                                                <span class="physio-patients-dropdown__badge physio-patients-dropdown__badge--system">In system</span>
                                            @endif
                                        </span>
                                        <span class="physio-patients-dropdown__meta">
                                            {{ $result['phone'] !== null && $result['phone'] !== '' ? $result['phone'] : '—' }}
                                            @if (! empty($result['email']))
                                                <span class="physio-patients-dropdown__meta-sep">·</span>
                                                <span class="physio-patients-dropdown__email">{{ $result['email'] }}</span>
                                            @endif
                                        </span>
                                    </span>

                                    <span class="physio-patients-dropdown__file">{{ $result['file_no'] ?? '' }}</span>
                                </button>
                            @endforeach

                            @if (blank($dropdownSearch))
                                <div class="physio-patients-dropdown__footer">Showing last 5 patients</div>
                            @endif
                        @endif
                    </div>
                @endif
            </div>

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
                                <td class="physio-patients-col physio-patients-col--nb">
                                    <span class="physio-patients-nb">{{ $loop->iteration }}</span>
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
                                        <p class="physio-patients-empty__title">No patients yet.</p>
                                        <p class="physio-patients-empty__sub">Click + Add Patient to register your first patient.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($showAddPatientModal)
            <div id="patient-create-modal" class="physio-patients-modal-backdrop" style="display: flex;" wire:click.self="closeAddPatientModal">
            <div
                class="physio-patients-modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="patient-create-modal-title"
                x-data="{
                    scrollToError() {
                        this.$nextTick(() => {
                            const firstError = this.$el.querySelector('.physio-patients-field__error');
                            if (firstError) {
                                firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            }
                        });
                    }
                }"
                @scroll-to-first-error.window="scrollToError()"
            >
                <h3 id="patient-create-modal-title" class="physio-patients-modal__title">Add Patient</h3>
                <form wire:submit="createPatient" class="physio-patients-modal-form">
                    @php
                        $identityLocked = $existingUserId !== null;
                        $lockedClass = $identityLocked ? ' physio-patients-field__input--locked' : '';
                        $lockedAttr = $identityLocked ? 'disabled' : '';
                    @endphp

                    @if ($identityLocked)
                        <div class="physio-patients-modal__notice" role="status">
                            <svg class="physio-patients-modal__notice-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="12" y1="16" x2="12" y2="12"/>
                                <line x1="12" y1="8" x2="12.01" y2="8"/>
                            </svg>
                            <span>Existing patient selected. Identity fields cannot be edited.</span>
                        </div>
                    @endif

                    <div class="physio-patients-modal-grid">
                        <div class="physio-patients-field">
                            <label class="physio-patients-field__label" for="create-first-name">First name <span class="physio-patients-req">*</span></label>
                            <input id="create-first-name" type="text" wire:model="createForm.first_name" class="physio-patients-field__input{{ $lockedClass }} @error('createForm.first_name') physio-patients-field__input--error @enderror" placeholder="First name" required {{ $lockedAttr }}>
                            @error('createForm.first_name')<p class="physio-patients-field__error">{{ $message }}</p>@enderror
                        </div>
                        <div class="physio-patients-field">
                            <label class="physio-patients-field__label" for="create-last-name">Last name <span class="physio-patients-req">*</span></label>
                            <input id="create-last-name" type="text" wire:model="createForm.last_name" class="physio-patients-field__input{{ $lockedClass }} @error('createForm.last_name') physio-patients-field__input--error @enderror" placeholder="Last name" required {{ $lockedAttr }}>
                            @error('createForm.last_name')<p class="physio-patients-field__error">{{ $message }}</p>@enderror
                        </div>
                        <div class="physio-patients-field physio-patients-field--full">
                            <label class="physio-patients-field__label" for="create-middle-name">Middle name <span class="physio-patients-optional">(optional)</span></label>
                            <input id="create-middle-name" type="text" wire:model="createForm.middle_name" class="physio-patients-field__input{{ $lockedClass }} @error('createForm.middle_name') physio-patients-field__input--error @enderror" placeholder="Middle name" {{ $lockedAttr }}>
                            @error('createForm.middle_name')<p class="physio-patients-field__error">{{ $message }}</p>@enderror
                        </div>
                        <div class="physio-patients-field">
                            <label class="physio-patients-field__label" for="create-date-of-birth">Date of birth <span class="physio-patients-req">*</span></label>
                            <input id="create-date-of-birth" type="date" wire:model="createForm.date_of_birth" class="physio-patients-field__input{{ $lockedClass }} @error('createForm.date_of_birth') physio-patients-field__input--error @enderror" required {{ $lockedAttr }}>
                            @error('createForm.date_of_birth')<p class="physio-patients-field__error" data-error>{{ $message }}</p>@enderror
                        </div>
                        <div class="physio-patients-field">
                            <label class="physio-patients-field__label" for="create-gender">Gender <span class="physio-patients-req">*</span></label>
                            <select id="create-gender" wire:model="createForm.gender" class="physio-patients-field__input{{ $lockedClass }} @error('createForm.gender') physio-patients-field__input--error @enderror" required {{ $lockedAttr }}>
                                <option value="">Select gender</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                            </select>
                            @error('createForm.gender')<p class="physio-patients-field__error">{{ $message }}</p>@enderror
                        </div>
                        <div class="physio-patients-field physio-patients-field--full">
                            <label class="physio-patients-field__label" for="create-phone">Phone <span class="physio-patients-req">*</span></label>
                            <input id="create-phone" type="tel" wire:model="createForm.phone" class="physio-patients-field__input{{ $lockedClass }} @error('createForm.phone') physio-patients-field__input--error @enderror" placeholder="+961..." required {{ $lockedAttr }}>
                            @error('createForm.phone')<p class="physio-patients-field__error" data-error>{{ $message }}</p>@enderror
                        </div>
                        <div class="physio-patients-field physio-patients-field--full">
                            <label class="physio-patients-field__label" for="create-email">Email <span class="physio-patients-optional">(optional)</span></label>
                            <input id="create-email" type="email" wire:model="createForm.email" class="physio-patients-field__input{{ $lockedClass }} @error('createForm.email') physio-patients-field__input--error @enderror" placeholder="email@example.com" {{ $lockedAttr }}>
                            @error('createForm.email')<p class="physio-patients-field__error" data-error>{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="physio-patients-modal-actions">
                        <button type="button" class="physio-patients-btn-cancel" wire:click="closeAddPatientModal">Cancel</button>
                        <button type="submit" class="physio-patients-btn-submit" wire:loading.attr="disabled">Create Patient</button>
                    </div>
                </form>
            </div>
            </div>
        @endif

        <div id="patient-edit-modal" class="physio-patients-modal-backdrop" style="display: none;">
            <div class="physio-patients-modal physio-patients-modal--compact" role="dialog" aria-modal="true">
                <h3 class="physio-patients-modal__title">Edit Patient</h3>
                <p class="physio-patients-modal__hint">Open the patient profile to update details.</p>
                <div class="physio-patients-modal-actions">
                    <button type="button" class="physio-patients-btn-cancel" id="close-edit-modal-btn">Close</button>
                </div>
            </div>
        </div>

        <div id="patient-delete-modal" class="physio-patients-modal-backdrop" style="display: none;">
            <div class="physio-patients-modal physio-patients-modal--compact" role="dialog" aria-modal="true">
                <div class="confirm-dialog" style="margin-top:0;">
                    <span>Are you sure you want to delete this patient?</span>
                    <div class="confirm-dialog-actions">
                        <button type="button" class="btn-cancel" id="cancel-delete-btn">Cancel</button>
                        <button type="button" class="btn-danger">Delete</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/filament/filament/patients.js') }}?v={{ filemtime(public_path('js/filament/filament/patients.js')) }}"></script>
</x-filament::page>
