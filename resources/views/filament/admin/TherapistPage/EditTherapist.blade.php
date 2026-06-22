<x-form-modal
    title="Edit therapist"
    subtitle="Update the therapist account and profile details."
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditTherapistModal"
    lock-when="editSubmitting"
    dialog-id="edit-therapist-modal"
>
        <form id="et-form" x-on:submit.prevent="submitEditTherapist($el)">
            <fieldset class="tm-form-body" x-bind:disabled="editSubmitting">

            {{-- hidden therapist id --}}
            <input type="hidden" name="therapist_id" wire:model="editData.therapist_id"/>

            {{-- ── SECTION 1: Account ── --}}
            <div class="tm-section">
                <p class="tm-section__title">Account</p>
                <div class="tm-grid">

                    <div class="tm-field">
                        <label for="et-first-name" class="tm-label">
                            First name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="et-first-name"
                            name="first_name"
                            type="text"
                            class="tm-input @error('editData.first_name') border-red-500 @enderror"
                            wire:model.blur="editData.first_name"
                            placeholder="Jane"
                            required
                        />
                        @error('editData.first_name')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="et-last-name" class="tm-label">
                            Last name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="et-last-name"
                            name="last_name"
                            type="text"
                            class="tm-input @error('editData.last_name') border-red-500 @enderror"
                            wire:model.blur="editData.last_name"
                            placeholder="Doe"
                            required
                        />
                        @error('editData.last_name')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="et-middle-name" class="tm-label">
                            Middle name <span style="font-weight:400;color:#9ca3af;">(optional)</span>
                        </label>
                        <input
                            id="et-middle-name"
                            name="middle_name"
                            type="text"
                            class="tm-input @error('editData.middle_name') border-red-500 @enderror"
                            wire:model.blur="editData.middle_name"
                            placeholder="Middle name"
                        />
                        @error('editData.middle_name')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="et-email" class="tm-label">
                            Email address <span class="tm-required">*</span>
                        </label>
                        <input
                            id="et-email"
                            name="email"
                            type="email"
                            class="tm-input @error('editData.email') border-red-500 @enderror"
                            wire:model.blur="editData.email"
                            placeholder="doctor@clinic.com"
                            required
                        />
                        @error('editData.email')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                </div>
            </div>

            <div class="tm-divider"></div>

            {{-- ── SECTION 2: Personal ── --}}
            <div class="tm-section">
                <p class="tm-section__title">Personal information</p>
                <div class="tm-grid">

                    <div class="tm-field">
                        <label for="et-phone" class="tm-label">
                            Phone number <span class="tm-required">*</span>
                        </label>
                        <input
                            id="et-phone"
                            name="phone"
                            type="tel"
                            class="tm-input @error('editData.phone') border-red-500 @enderror"
                            wire:model.blur="editData.phone"
                            placeholder="+9613000001"
                            required
                        />
                        @error('editData.phone')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="et-date-of-birth" class="tm-label">
                            Date of birth <span class="tm-required">*</span>
                        </label>
                        <input
                            id="et-date-of-birth"
                            name="date_of_birth"
                            type="date"
                            class="tm-input @error('editData.date_of_birth') border-red-500 @enderror"
                            max="{{ now()->format('Y-m-d') }}"
                            wire:model.blur="editData.date_of_birth"
                            required
                        />
                        @error('editData.date_of_birth')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                </div>
            </div>

            <div class="tm-divider"></div>

            {{-- ── SECTION 3: Professional ── --}}
            <div class="tm-section">
                <p class="tm-section__title">Professional details</p>
                <div class="tm-grid">

                    <div class="tm-field">
                        <label for="et-type" class="tm-label">
                            Therapist type <span class="tm-required">*</span>
                        </label>
                        <select
                            id="et-type"
                            name="type"
                            class="tm-input @error('editData.type') border-red-500 @enderror"
                            wire:model.blur="editData.type"
                            required
                        >
                            <option value="">Select type…</option>
                            @foreach (\App\Domains\Therapists\Enums\TherapistType::cases() as $therapistTypeCase)
                                <option value="{{ $therapistTypeCase->value }}">{{ $therapistTypeCase->value }}</option>
                            @endforeach
                        </select>
                        @error('editData.type')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="et-license" class="tm-label">
                            License number
                        </label>
                        <input
                            id="et-license"
                            name="license_nb"
                            type="text"
                            class="tm-input @error('editData.license_nb') border-red-500 @enderror"
                            wire:model.blur="editData.license_nb"
                            placeholder="e.g. PT-2024-00123"
                        />
                        @error('editData.license_nb')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="et-clinic" class="tm-label">
                            Clinic address
                        </label>
                        <input
                            id="et-clinic"
                            name="clinic_address"
                            type="text"
                            class="tm-input @error('editData.clinic_address') border-red-500 @enderror"
                            wire:model.blur="editData.clinic_address"
                            placeholder="123 Main St, City, State"
                        />
                        @error('editData.clinic_address')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                </div>
            </div>

            </fieldset>

            {{-- FOOTER --}}
            <div class="tm-footer">
                <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="editSubmitting" x-on:click="closeEditTherapistModal()">
                    Cancel
                </button>
                <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="editSubmitting">
                    <x-loading.busy-button alpine-busy="editSubmitting" idle-label="Save changes" busy-label="Saving…" />
                </button>
            </div>

        </form>
</x-form-modal>
