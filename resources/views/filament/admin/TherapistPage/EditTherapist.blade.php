<div
    id="et-overlay"
    class="tm-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="et-title"
>
    <div class="tm-modal">

        {{-- HEADER --}}
        <div class="tm-modal__header">
            <div>
                <h2 id="et-title" class="tm-modal__title">
                    Edit therapist
                </h2>
                <p class="tm-modal__subtitle">
                    Update the therapist account and profile details.
                </p>
            </div>
            <button
                id="et-close"
                type="button"
                aria-label="Close"
                class="tm-modal__close"
            >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6 6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- FORM --}}
        <form id="et-form" wire:submit="updateTherapistData" novalidate>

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
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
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
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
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
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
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
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="et-password" class="tm-label">
                            New password <span class="tm-hint">(leave blank to keep current)</span>
                        </label>
                        <div class="tm-input-wrap">
                            <input
                                id="et-password"
                                name="password"
                                type="password"
                                class="tm-input tm-input--password @error('editData.password') border-red-500 @enderror"
                                wire:model.blur="editData.password"
                                placeholder="Min. 8 characters"
                                autocomplete="new-password"
                            />
                            <button id="et-pw-toggle" type="button" class="tm-input-toggle" aria-label="Toggle password visibility">
                                <svg id="et-pw-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>
                        </div>
                        @error('editData.password')
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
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
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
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
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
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
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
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
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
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
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                        @enderror
                    </div>

                </div>
            </div>

            <div class="tm-divider"></div>

            {{-- ── SECTION 4: Subscription ── --}}
            <div class="tm-section">
                <p class="tm-section__title">Subscription</p>
                <div class="tm-grid">

                    <div class="tm-field">
                        <label for="et-plan" class="tm-label">
                            Plan <span class="tm-required">*</span>
                        </label>
                        <select
                            id="et-plan"
                            name="plan_id"
                            class="tm-input @error('editData.plan_id') border-red-500 @enderror"
                            wire:model.blur="editData.plan_id"
                            required
                        >
                            <option value="">Select plan…</option>
                            @foreach($this->selectableSubscriptionPlans as $plan)
                                <option value="{{ $plan->id }}">
                                    {{ ucfirst($plan->name) }} — ${{ number_format((float) $plan->price, 0) }} / mo
                                </option>
                            @endforeach
                        </select>
                        @error('editData.plan_id')
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="et-duration" class="tm-label">
                            Duration <span class="tm-hint">(optional)</span>
                        </label>
                        <select
                            id="et-duration"
                            name="duration_months"
                            class="tm-input @error('editData.duration_months') border-red-500 @enderror"
                            wire:model.blur="editData.duration_months"
                        >
                            <option value="">Don't change</option>
                            <option value="3">3 months</option>
                            <option value="6">6 months</option>
                            <option value="12">12 months</option>
                        </select>
                        @error('editData.duration_months')
                            <span class="text-red-500 text-sm mt-1 block">{{ $message }}</span>
                        @enderror
                    </div>

                </div>
            </div>

            {{-- FOOTER --}}
            <div class="tm-footer">
                <button id="et-cancel" type="button" class="tm-btn tm-btn--cancel">
                    Cancel
                </button>
                <button
                    id="et-submit"
                    type="submit"
                    class="tm-btn tm-btn--primary"
                    wire:loading.attr="disabled"
                    wire:target="updateTherapistData"
                >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v14a2 2 0 0 1-2 2z"/>
                        <polyline points="17 21 17 13 7 13 7 21"/>
                        <polyline points="7 3 7 8 15 8"/>
                    </svg>
                    <span wire:loading.remove wire:target="updateTherapistData">Save changes</span>
                    <span wire:loading wire:target="updateTherapistData">Saving…</span>
                </button>
            </div>

        </form>
    </div>
</div>
