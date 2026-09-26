{{--
    Add Patient modal — converted to the shared <x-form-modal> pattern.

    Visibility is owned by Alpine via the parent page's
    `createModalOpen` state. The wire-reset-method is the public
    `resetAddModal()` on the nested PhysioPatientModal Livewire
    component, which clears every addForm_* field, resets
    searchState back to 'idle', and wipes the error bag. The shared
    CSS (`form-modal.css`) is linked from the parent page.

    The modal carries three terminal search states beyond 'idle':
    'results', 'toomany', 'notfound'. Each state branch renders
    inside the same modal shell so the form values typed for the
    initial search remain visible on every screen — the therapist
    never has to re-key information when the flow forks.
--}}
<x-form-modal
    title="Add patient"
    title-help="Search needs a phone or any 2 fields. To create, enter first name, last name, and phone — or a complete guardian set when guardian is enabled."
    alpine-show="createModalOpen"
    alpine-close-method="addPatientDraftAccidentalClose(addPatientWire())"
    lock-when="(patientSearchSubmitting || patientCreateSubmitting || createPatientDirectlySubmitting || addExistingPatientSubmitting || forceCreateStateSubmitting || patientStateSubmitting)"
    dialog-id="ap"
>
    <x-modal-draft-restored prefix="addPatient" />
    @if ($errors->has('addForm_phone'))
        <p class="tm-error tm-error--banner" role="alert">{{ $errors->first('addForm_phone') }}</p>
    @endif
    <fieldset
        wire:ignore
        class="tm-form-body"
        x-bind:disabled="patientSearchSubmitting || patientCreateSubmitting || createPatientDirectlySubmitting || addExistingPatientSubmitting || forceCreateStateSubmitting || patientStateSubmitting"
        x-on:input.debounce.400ms="addPatientDraftQueueSave(addPatientWire())"
        x-on:change="addPatientDraftQueueSave(addPatientWire())"
    >
    <div x-data="{ hasGuardian: @entangle('addForm_hasGuardian').live }">
    <div class="tm-section">
        <p class="tm-section__title">Patient information</p>
        <div class="tm-grid">
            <div class="tm-field">
                <label for="ap-phone" class="tm-label">
                    Phone number
                    <span class="tm-required" x-show="!hasGuardian" x-cloak>*</span>
                    <span class="tm-hint" x-show="hasGuardian" x-cloak>(optional when guardian details below are complete)</span>
                </label>
                <x-phone-country-input id="ap-phone" model="addForm_phone" :value="$addForm_phone ?? ''" class="tm-input @error('addForm_phone') is-invalid @enderror" placeholder="81 234 567" />
                @error('addForm_phone')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="tm-field">
                <label for="ap-email" class="tm-label">
                    Email <span class="tm-hint">(optional)</span>
                </label>
                <input
                    id="ap-email"
                    name="email"
                    type="email"
                    wire:model.blur="addForm_email"
                    placeholder="email@example.com"
                    autocomplete="off"
                    maxlength="255"
                    class="tm-input @error('addForm_email') is-invalid @enderror"
                />
                @error('addForm_email')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="tm-grid tm-grid--names">
                <div class="tm-field">
                    <label for="ap-first-name" class="tm-label">
                        First name <span class="tm-required">*</span>
                    </label>
                    <input
                        id="ap-first-name"
                        name="first_name"
                        type="text"
                        wire:model.blur="addForm_firstName"
                        placeholder="First name"
                        autocomplete="off"
                        maxlength="100"
                        class="tm-input @error('addForm_firstName') is-invalid @enderror"
                        x-name-capitalize
                    />
                    @error('addForm_firstName')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="tm-field">
                    <label for="ap-middle-name" class="tm-label">
                        Middle name <span class="tm-hint">(optional)</span>
                    </label>
                    <input
                        id="ap-middle-name"
                        name="middle_name"
                        type="text"
                        wire:model.blur="addForm_middleName"
                        placeholder="Middle name"
                        autocomplete="off"
                        maxlength="100"
                        class="tm-input @error('addForm_middleName') is-invalid @enderror"
                        x-name-capitalize
                    />
                    @error('addForm_middleName')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="tm-field">
                    <label for="ap-last-name" class="tm-label">
                        Last name <span class="tm-required">*</span>
                    </label>
                    <input
                        id="ap-last-name"
                        name="last_name"
                        type="text"
                        wire:model.blur="addForm_lastName"
                        placeholder="Last name"
                        autocomplete="off"
                        maxlength="100"
                        class="tm-input @error('addForm_lastName') is-invalid @enderror"
                        x-name-capitalize
                    />
                    @error('addForm_lastName')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            <div class="tm-field">
                <label for="ap-dob" class="tm-label">
                    Date of birth <span class="tm-hint">(optional)</span>
                </label>
                <input
                    id="ap-dob"
                    name="date_of_birth"
                    type="date"
                    wire:model.blur="addForm_dob"
                    min="1900-01-01"
                    max="{{ now()->subDay()->toDateString() }}"
                    class="tm-input @error('addForm_dob') is-invalid @enderror"
                />
                @error('addForm_dob')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="tm-field">
                <label for="ap-gender" class="tm-label">
                    Gender <span class="tm-hint">(optional)</span>
                </label>
                <select
                    id="ap-gender"
                    name="gender"
                    wire:model.blur="addForm_gender"
                    class="tm-input @error('addForm_gender') is-invalid @enderror"
                >
                    <option value="">— Select —</option>
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                </select>
                @error('addForm_gender')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="tm-field tm-field--full">
                <p class="tm-label">
                    Practice setting <span class="tm-hint">(optional)</span>
                </p>
                <p class="tm-hint tm-hint--section">Leave unchecked to default to clinic. Patients can be both clinic and private.</p>
                <div
                    class="tm-practice-check-group @if ($errors->has('addForm_isClinicPatient') || $errors->has('addForm_isPrivatePatient')) is-invalid @endif"
                    role="group"
                    aria-label="Practice setting"
                >
                    <label for="ap-is-clinic-patient" class="tm-export-check tm-practice-check">
                        <input
                            id="ap-is-clinic-patient"
                            name="is_clinic_patient"
                            type="checkbox"
                            wire:model="addForm_isClinicPatient"
                        />
                        <span>Clinic patient</span>
                    </label>
                    <label for="ap-is-private-patient" class="tm-export-check tm-practice-check">
                        <input
                            id="ap-is-private-patient"
                            name="is_private_patient"
                            type="checkbox"
                            wire:model="addForm_isPrivatePatient"
                        />
                        <span>Private patient</span>
                    </label>
                </div>
                @if ($errors->has('addForm_isClinicPatient') || $errors->has('addForm_isPrivatePatient'))
                    <span class="tm-error">{{ $errors->first('addForm_isClinicPatient') ?: $errors->first('addForm_isPrivatePatient') }}</span>
                @endif
            </div>
        </div>
    </div>

    <div class="tm-section">
        <div class="tm-guardian-toggle">
            <label class="tm-toggle" for="ap-has-guardian">
                <span class="tm-guardian-toggle__title">Has a guardian</span>
                <input
                    id="ap-has-guardian"
                    name="has_guardian"
                    type="checkbox"
                    x-model="hasGuardian"
                    x-bind:aria-checked="hasGuardian.toString()"
                />
                <span class="tm-toggle__track" aria-hidden="true"></span>
                <span class="tm-toggle__text" x-text="hasGuardian ? 'On' : 'Off'"></span>
            </label>
        </div>

        <p class="tm-hint tm-hint--section tm-guardian-toggle__hint" x-show="hasGuardian" x-cloak>
            All four guardian fields are required together — a partial set is not enough.
        </p>

        <div class="tm-grid" x-show="hasGuardian" x-cloak>
                <div class="tm-field">
                    <label for="ap-guardian-first-name" class="tm-label">
                        Guardian first name <span class="tm-required">*</span>
                    </label>
                    <input
                        id="ap-guardian-first-name"
                        name="guardian_first_name"
                        type="text"
                        wire:model.blur="addForm_guardianFirstName"
                        placeholder="Guardian first name"
                        autocomplete="off"
                        maxlength="100"
                        class="tm-input @error('addForm_guardianFirstName') is-invalid @enderror"
                        x-name-capitalize
                    />
                    @error('addForm_guardianFirstName')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="tm-field">
                    <label for="ap-guardian-last-name" class="tm-label">
                        Guardian last name <span class="tm-required">*</span>
                    </label>
                    <input
                        id="ap-guardian-last-name"
                        name="guardian_last_name"
                        type="text"
                        wire:model.blur="addForm_guardianLastName"
                        placeholder="Guardian last name"
                        autocomplete="off"
                        maxlength="100"
                        class="tm-input @error('addForm_guardianLastName') is-invalid @enderror"
                        x-name-capitalize
                    />
                    @error('addForm_guardianLastName')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="tm-field tm-field--full">
                    <label for="ap-guardian-phone" class="tm-label">
                        Guardian phone <span class="tm-required">*</span>
                    </label>
                    <x-phone-country-input id="ap-guardian-phone" model="addForm_guardianPhone" :value="$addForm_guardianPhone ?? ''" class="tm-input @error('addForm_guardianPhone') is-invalid @enderror" blur />
                    @error('addForm_guardianPhone')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="tm-field tm-field--full">
                    <label for="ap-guardian-relationship" class="tm-label">
                        Guardian relationship <span class="tm-required">*</span>
                    </label>
                    <select
                        id="ap-guardian-relationship"
                        name="guardian_relationship"
                        wire:model.blur="addForm_guardianRelationship"
                        class="tm-input @error('addForm_guardianRelationship') is-invalid @enderror"
                    >
                        <option value="">— Select —</option>
                        <option value="mother">Mother</option>
                        <option value="father">Father</option>
                        <option value="legal guardian">Legal Guardian</option>
                        <option value="grandparent">Grandparent</option>
                        <option value="sibling">Sibling</option>
                        <option value="other">Other</option>
                    </select>
                    @error('addForm_guardianRelationship')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>
    </div>
    </div>

    {{--
        State 'results': 1–20 candidate matches. Each card is either
        "Add" (not yet linked to this therapist) or "Your patient"
        (already linked). The already_mine flag is precomputed inside
        searchPatient() so the same template covers both cases. The
        scrollable container caps vertical growth so the action
        buttons in the footer stay reachable even when 20 cards are
        rendered.
    --}}
    @if ($searchState === 'results' && count($searchResults) > 0)
        <div class="tm-divider"></div>
        <div class="tm-section">
            <p class="tm-section__title">
                {{ count($searchResults) }}
                {{ count($searchResults) === 1 ? 'patient' : 'patients' }}
                found — select the correct one
            </p>

            <div class="max-h-80 overflow-y-auto flex flex-col gap-2 pr-1">
                @foreach ($searchResults as $result)
                    @if ($result['already_mine'])
                        <a
                            href="{{ $result['profile_url'] }}"
                            wire:key="add-patient-result-{{ $result['encrypted_user_id'] }}"
                            class="rounded-lg border border-emerald-200 bg-emerald-50/70 py-2.5 px-3 flex items-center justify-between gap-3 text-inherit no-underline transition hover:bg-emerald-100/60 dark:border-emerald-800/40 dark:bg-emerald-950/20 dark:hover:bg-emerald-900/30"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="size-[34px] rounded-full shrink-0 bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300 text-[11px] font-semibold flex items-center justify-center">
                                    {{ $result['initials'] !== '' ? $result['initials'] : '?' }}
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs sm:text-[13px] font-medium text-gray-900 dark:text-white truncate">
                                        {{ $result['full_name'] !== '' ? $result['full_name'] : '—' }}
                                    </div>
                                    <div class="text-[11px] mt-0.5 text-gray-500 dark:text-gray-400">
                                        @if (! empty($result['phone']))
                                            @phoneDisplay($result['phone_display'] ?? $result['phone'] ?? null)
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

                            <span class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400 whitespace-nowrap shrink-0">
                                ✓ Your patient
                            </span>
                        </a>
                    @else
                        <div
                            wire:key="add-patient-result-{{ $result['encrypted_user_id'] }}"
                            class="rounded-lg border border-gray-200 bg-white py-2.5 px-3 flex items-center justify-between gap-3 shadow-xs dark:border-white/10 dark:bg-gray-800/80"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="size-[34px] rounded-full shrink-0 bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300 text-[11px] font-semibold flex items-center justify-center">
                                    {{ $result['initials'] !== '' ? $result['initials'] : '?' }}
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs sm:text-[13px] font-medium text-gray-900 dark:text-white truncate">
                                        {{ $result['full_name'] !== '' ? $result['full_name'] : '—' }}
                                    </div>
                                    <div class="text-[11px] mt-0.5 text-gray-500 dark:text-gray-400">
                                        @if (! empty($result['phone']))
                                            @phoneDisplay($result['phone_display'] ?? $result['phone'] ?? null)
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

                            <button
                                type="button"
                                class="physio-add-patient-result__add-btn"
                                x-bind:disabled="addExistingPatientSubmitting"
                                x-on:click="runWire('addExistingPatientSubmitting', () => addPatientWire().addExistingPatient('{{ $result['encrypted_user_id'] }}'))"
                            >
                                <x-loading.busy-button alpine-busy="addExistingPatientSubmitting" idle-label="Add" busy-label="Adding…" />
                            </button>
                        </div>
                    @endif
                @endforeach

                {{--
                    Escape hatch: the result list does not show the patient
                    the therapist actually means to onboard. Flips
                    searchState straight to 'notfound' (preserving the
                    typed form values) so the next click is "Create
                    patient" rather than a full re-search round-trip.
                --}}
                <button
                    type="button"
                    x-bind:disabled="forceCreateStateSubmitting"
                    x-on:click="runWire('forceCreateStateSubmitting', () => addPatientWire().forceCreateState())"
                    class="w-full py-2.5 px-3 text-xs font-medium border border-dashed border-sky-300 dark:border-sky-500/40 rounded-lg bg-white dark:bg-gray-800/60 text-sky-700 dark:text-sky-400 cursor-pointer flex items-center justify-center gap-1.5 hover:bg-sky-50/50 dark:hover:bg-sky-950/30 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    <x-physio.icon name="plus" class="pp-icon pp-icon--sm" aria-hidden="true" x-show="!forceCreateStateSubmitting" />
                    <x-loading.busy-button alpine-busy="forceCreateStateSubmitting" idle-label="None of these — create new patient" busy-label="Switching…" />
                </button>
            </div>
        </div>
    @endif

    {{--
        State 'toomany': > 20 matches. Showing a truncated subset
        would risk hiding the row the therapist is actually looking
        for, so the UI refuses to guess and asks for a narrower
        query instead.
    --}}
    @if ($searchState === 'toomany')
        <div class="tm-divider"></div>
        <div class="tm-section">
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 sm:px-3.5 text-center dark:border-amber-500/30 dark:bg-amber-950/20">
                <p class="text-xs sm:text-[13px] font-medium text-amber-800 dark:text-amber-300 mb-1">
                    Too many results
                </p>
                <p class="text-xs text-amber-700 dark:text-amber-400">
                    More than 20 patients match. Add a date of birth, email,
                    or more of the name to narrow the search.
                </p>
            </div>
        </div>
    @endif

    {{-- State 'notfound': offer to create with the entered data. --}}
    @if ($searchState === 'notfound')
        @php
            $summaryFirst = trim((string) $addForm_firstName);
            $summaryMiddle = trim((string) $addForm_middleName);
            $summaryLast = trim((string) $addForm_lastName);
            $summaryName = trim(implode(' ', array_filter([
                $summaryFirst !== '' ? $summaryFirst : null,
                $summaryMiddle !== '' ? $summaryMiddle : null,
                $summaryLast !== '' ? $summaryLast : null,
            ])));
            $summaryPhone = trim((string) $addForm_phone);
            $summaryEmail = trim((string) $addForm_email);
            $summaryGender = trim((string) $addForm_gender);
            $summaryDobRaw = trim((string) $addForm_dob);
            $summaryDob = '';
            if ($summaryDobRaw !== '') {
                try {
                    $summaryDob = \Carbon\Carbon::parse($summaryDobRaw)->format('M d, Y');
                } catch (\Throwable $e) {
                    $summaryDob = $summaryDobRaw;
                }
            }
        @endphp

        <div class="tm-divider"></div>
        <div class="tm-section">
            <p class="text-xs sm:text-[13px] text-gray-500 dark:text-gray-400 mb-3 text-center">
                No patient found with this information.
            </p>

            <p class="tm-section__title">
                Patient will be created with this information
            </p>
            <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-2.5 sm:px-3 text-xs text-gray-900 dark:border-white/10 dark:bg-gray-800/50 dark:text-white space-y-1">
                @if ($summaryName !== '')
                    <div class="flex gap-1.5 py-0.5">
                        <span class="min-w-[90px] text-gray-500 dark:text-gray-400">Name:</span>
                        <span class="text-gray-900 dark:text-white font-medium">{{ $summaryName }}</span>
                    </div>
                @endif
                @if ($summaryPhone !== '')
                    <div class="flex gap-1.5 py-0.5">
                        <span class="min-w-[90px] text-gray-500 dark:text-gray-400">Phone:</span>
                        <span class="text-gray-900 dark:text-white font-medium">@phoneDisplay($summaryPhone !== '' ? $summaryPhone : null)</span>
                    </div>
                @endif
                @if ($summaryDob !== '')
                    <div class="flex gap-1.5 py-0.5">
                        <span class="min-w-[90px] text-gray-500 dark:text-gray-400">Date of birth:</span>
                        <span class="text-gray-900 dark:text-white font-medium">{{ $summaryDob }}</span>
                    </div>
                @endif
                @if ($summaryGender !== '')
                    <div class="flex gap-1.5 py-0.5">
                        <span class="min-w-[90px] text-gray-500 dark:text-gray-400">Gender:</span>
                        <span class="text-gray-900 dark:text-white font-medium">{{ ucfirst($summaryGender) }}</span>
                    </div>
                @endif
                @if ($summaryEmail !== '')
                    <div class="flex gap-1.5 py-0.5">
                        <span class="min-w-[90px] text-gray-500 dark:text-gray-400">Email:</span>
                        <span class="text-gray-900 dark:text-white font-medium">{{ $summaryEmail }}</span>
                    </div>
                @endif
            </div>
        </div>
    @endif

    </fieldset>

    {{--
        Footer: state-specific primary action plus a Cancel /
        Search-again secondary that takes the therapist back to a
        clean form without losing the typed data.
    --}}
    <div class="tm-footer">
        @if ($searchState === 'idle')
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="patientSearchSubmitting || createPatientDirectlySubmitting"
                x-on:click="if (!patientSearchSubmitting && !createPatientDirectlySubmitting) addPatientDraftCancel(addPatientWire())"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--secondary px-5"
                x-bind:disabled="createPatientDirectlySubmitting || patientSearchSubmitting"
                x-on:click="submitCreatePatientDirectly()"
            >
                <x-loading.busy-button alpine-busy="createPatientDirectlySubmitting" idle-label="+ Create patient" busy-label="Creating…" />
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="patientSearchSubmitting || createPatientDirectlySubmitting"
                x-on:click="submitPatientSearch()"
            >
                <x-loading.busy-button alpine-busy="patientSearchSubmitting" idle-label="Search" busy-label="Searching…" />
            </button>
        @elseif ($searchState === 'results' || $searchState === 'toomany')
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="patientStateSubmitting"
                x-on:click="resetPatientSearchState()"
            >
                <x-loading.busy-button alpine-busy="patientStateSubmitting" idle-label="← Search again" busy-label="Resetting…" />
            </button>
        @elseif ($searchState === 'notfound')
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="patientStateSubmitting || patientCreateSubmitting"
                x-on:click="resetPatientSearchState()"
            >
                <x-loading.busy-button alpine-busy="patientStateSubmitting" idle-label="← Search again" busy-label="Resetting…" />
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="patientCreateSubmitting || patientStateSubmitting"
                x-on:click="submitCreatePatient()"
            >
                <x-loading.busy-button alpine-busy="patientCreateSubmitting" idle-label="Create new patient" busy-label="Creating…" />
            </button>
        @endif
    </div>
</x-form-modal>
