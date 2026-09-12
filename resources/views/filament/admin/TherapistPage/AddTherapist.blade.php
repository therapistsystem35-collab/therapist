<x-form-modal
    title="Add new therapist"
    subtitle="Required: first name, last name, phone, plan, and duration. Everything else is optional."
    alpine-show="createModalOpen"
    wire-reset-method="resetCreateForm"
    alpine-close-method="closeCreateTherapistModal"
    lock-when="therapistCreateSubmitting"
    dialog-id="at"
>
    <form
        id="at-form"
        x-data="therapistCreateFormValidator(@js($this->plansPayload))"
        x-on:close-create-therapist-modal.window="clearErrors(); resetSubscription(); resetCreateModalScroll()"
        x-on:reset-therapist-create-client-errors.window="clearErrors(); resetSubscription(); resetCreateModalScroll()"
    >
        <fieldset class="tm-form-body" x-bind:disabled="submitting">
        <div class="tm-section">
            <p class="tm-section__title">Personal information</p>
            <div class="tm-grid">
                <div class="tm-grid tm-grid--names">
                    <div class="tm-field">
                        <label for="at-first-name" class="tm-label">
                            First name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="at-first-name"
                            name="first_name"
                            type="text"
                            wire:model="createData.first_name"
                            placeholder="Jane"
                            required
                            minlength="1"
                            maxlength="100"
                            x-name-capitalize
                            x-on:blur="onFieldBlur('first_name', $event)"
                            x-on:input="onFieldInput('first_name', $event)"
                            class="tm-input @error('createData.first_name') is-invalid @enderror"
                            {!! \App\Core\Support\FormFieldA11y::toHtml('createData.first_name', $errors) !!}
                            x-bind:class="{ 'is-invalid': fieldInvalid('first_name') }"
                        />
                        <x-form-field-error field="first_name" wire-key="createData.first_name" />
                    </div>

                    <div class="tm-field">
                        <label for="at-middle-name" class="tm-label">
                            Middle name <span class="tm-hint">(optional)</span>
                        </label>
                        <input
                            id="at-middle-name"
                            name="middle_name"
                            type="text"
                            wire:model="createData.middle_name"
                            placeholder="Middle name"
                            maxlength="100"
                            x-name-capitalize
                            x-on:blur="onFieldBlur('middle_name', $event)"
                            x-on:input="onFieldInput('middle_name', $event)"
                            class="tm-input @error('createData.middle_name') is-invalid @enderror"
                            {!! \App\Core\Support\FormFieldA11y::toHtml('createData.middle_name', $errors) !!}
                            x-bind:class="{ 'is-invalid': fieldInvalid('middle_name') }"
                        />
                        <x-form-field-error field="middle_name" wire-key="createData.middle_name" />
                    </div>

                    <div class="tm-field">
                        <label for="at-last-name" class="tm-label">
                            Last name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="at-last-name"
                            name="last_name"
                            type="text"
                            wire:model="createData.last_name"
                            placeholder="Doe"
                            required
                            minlength="1"
                            maxlength="100"
                            x-name-capitalize
                            x-on:blur="onFieldBlur('last_name', $event)"
                            x-on:input="onFieldInput('last_name', $event)"
                            class="tm-input @error('createData.last_name') is-invalid @enderror"
                            {!! \App\Core\Support\FormFieldA11y::toHtml('createData.last_name', $errors) !!}
                            x-bind:class="{ 'is-invalid': fieldInvalid('last_name') }"
                        />
                        <x-form-field-error field="last_name" wire-key="createData.last_name" />
                    </div>
                </div>

                <div class="tm-field">
                    <label for="at-phone" class="tm-label">
                        Phone number <span class="tm-required">*</span>
                    </label>
                    <x-phone-country-input id="at-phone" model="createData.phone" :value="$createData['phone'] ?? ''" class="tm-input @error('createData.phone') is-invalid @enderror" error-wire-key="createData.phone" />
                    <x-form-field-error field="phone" wire-key="createData.phone" />
                </div>

                <div class="tm-field">
                    <label for="at-date-of-birth" class="tm-label">
                        Date of birth <span class="tm-hint">(optional)</span>
                    </label>
                    <input
                        id="at-date-of-birth"
                        name="date_of_birth"
                        type="date"
                        min="1900-01-01"
                        max="{{ now()->format('Y-m-d') }}"
                        wire:model="createData.date_of_birth"
                        x-on:blur="onFieldBlur('date_of_birth', $event)"
                        x-on:input="onFieldInput('date_of_birth', $event)"
                        class="tm-input @error('createData.date_of_birth') is-invalid @enderror"
                        {!! \App\Core\Support\FormFieldA11y::toHtml('createData.date_of_birth', $errors) !!}
                        x-bind:class="{ 'is-invalid': fieldInvalid('date_of_birth') }"
                    />
                    <x-form-field-error field="date_of_birth" wire-key="createData.date_of_birth" />
                </div>
            </div>
        </div>

        <div class="tm-divider"></div>

        <div class="tm-section">
            <p class="tm-section__title">Professional details</p>
            <div class="tm-grid">
                <div class="tm-field">
                    <label for="at-type" class="tm-label">
                        Therapist type <span class="tm-hint">(optional)</span>
                    </label>
                    <select
                        id="at-type"
                        name="type"
                        wire:model="createData.type"
                        x-on:blur="onFieldBlur('type', $event)"
                        x-on:change="onFieldInput('type', $event); onFieldBlur('type', $event)"
                        class="tm-input @error('createData.type') is-invalid @enderror"
                        {!! \App\Core\Support\FormFieldA11y::toHtml('createData.type', $errors) !!}
                        x-bind:class="{ 'is-invalid': fieldInvalid('type') }"
                    >
                        <option value="" @selected($createData['type'] === '')>Select type…</option>
                        @foreach (\App\Domains\Therapists\Enums\TherapistType::cases() as $therapistType)
                            <option value="{{ $therapistType->value }}">{{ $therapistType->value }}</option>
                        @endforeach
                    </select>
                    <x-form-field-error field="type" wire-key="createData.type" />
                </div>

                <div class="tm-field">
                    <label for="at-license-nb" class="tm-label">License number</label>
                    <input
                        id="at-license-nb"
                        name="license_nb"
                        type="text"
                        wire:model="createData.license_nb"
                        placeholder="e.g. PT-2024-00123"
                        maxlength="50"
                        pattern="[A-Za-z0-9\-]+"
                        title="Letters, numbers, and hyphens only"
                        x-on:blur="onFieldBlur('license_nb', $event)"
                        x-on:input="onFieldInput('license_nb', $event)"
                        class="tm-input @error('createData.license_nb') is-invalid @enderror"
                        {!! \App\Core\Support\FormFieldA11y::toHtml('createData.license_nb', $errors) !!}
                        x-bind:class="{ 'is-invalid': fieldInvalid('license_nb') }"
                    />
                    <x-form-field-error field="license_nb" wire-key="createData.license_nb" />
                </div>

                <div class="tm-field">
                    <label for="at-email" class="tm-label">
                        Email address <span class="tm-hint">(optional)</span>
                    </label>
                    <input
                        id="at-email"
                        name="email"
                        type="email"
                        wire:model="createData.email"
                        placeholder="doctor@clinic.com"
                        maxlength="255"
                        autocomplete="off"
                        x-on:blur="onFieldBlur('email', $event)"
                        x-on:input="onFieldInput('email', $event)"
                        class="tm-input @error('createData.email') is-invalid @enderror"
                        {!! \App\Core\Support\FormFieldA11y::toHtml('createData.email', $errors) !!}
                        x-bind:class="{ 'is-invalid': fieldInvalid('email') }"
                    />
                    <x-form-field-error field="email" wire-key="createData.email" />
                </div>

                <div class="tm-field">
                    <label for="at-clinic-address" class="tm-label">Clinic address</label>
                    <input
                        id="at-clinic-address"
                        name="clinic_address"
                        type="text"
                        wire:model="createData.clinic_address"
                        placeholder="123 Main St, City, State"
                        maxlength="255"
                        x-on:blur="onFieldBlur('clinic_address', $event)"
                        x-on:input="onFieldInput('clinic_address', $event)"
                        class="tm-input @error('createData.clinic_address') is-invalid @enderror"
                        {!! \App\Core\Support\FormFieldA11y::toHtml('createData.clinic_address', $errors) !!}
                        x-bind:class="{ 'is-invalid': fieldInvalid('clinic_address') }"
                    />
                    <x-form-field-error field="clinic_address" wire-key="createData.clinic_address" />
                </div>
            </div>
            <p class="tm-hint tm-hint--section">A WhatsApp activation link will be sent so the therapist can set their password.</p>
        </div>

        <div class="tm-divider"></div>

        <div class="tm-section">
            <p class="tm-section__title">Account access</p>
            <div class="tm-grid">
                <div class="tm-field">
                    <label for="at-password" class="tm-label">Password</label>
                    <div
                        class="tm-input-wrap"
                        x-data="{
                            show: false,
                            generatePassword() {
                                const alphabet = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#$%';
                                const bytes = new Uint32Array(14);
                                crypto.getRandomValues(bytes);
                                let password = '';
                                for (const byte of bytes) {
                                    password += alphabet[byte % alphabet.length];
                                }
                                const self = this;
                                $wire.setGeneratedPassword(password).then(function () {
                                    self.show = true;
                                    self.$nextTick(function () {
                                        const pwd = document.getElementById('at-password');
                                        const conf = document.getElementById('at-password-confirmation');
                                        if (pwd) {
                                            pwd.dispatchEvent(new Event('input', { bubbles: true }));
                                        }
                                        if (conf) {
                                            conf.dispatchEvent(new Event('input', { bubbles: true }));
                                        }
                                    });
                                });
                            },
                        }"
                    >
                        <input
                            id="at-password"
                            name="password"
                            x-bind:type="show ? 'text' : 'password'"
                            wire:model="createData.password"
                            autocomplete="new-password"
                            x-on:blur="onFieldBlur('password', $event)"
                            x-on:input="onFieldInput('password', $event)"
                            class="tm-input tm-input--with-actions @error('createData.password') is-invalid @enderror"
                            {!! \App\Core\Support\FormFieldA11y::toHtml('createData.password', $errors) !!}
                            x-bind:class="{ 'is-invalid': fieldInvalid('password') }"
                        />
                        <div class="tm-input-actions">
                            <button
                                type="button"
                                class="tm-input-toggle"
                                x-on:click="generatePassword()"
                                title="Generate password"
                                aria-label="Generate password"
                            >
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1 1 21.75 8.25Z"/>
                                </svg>
                            </button>
                            <button
                                type="button"
                                class="tm-input-toggle"
                                x-on:click="show = !show"
                                x-bind:aria-label="show ? 'Hide password' : 'Show password'"
                                x-bind:aria-pressed="show.toString()"
                                title="Show or hide password"
                            >
                                <svg x-show="!show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                </svg>
                                <svg x-show="show" x-cloak viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                    <x-form-field-error field="password" wire-key="createData.password" />
                </div>

                <div class="tm-field">
                    <label for="at-password-confirmation" class="tm-label">Confirm password</label>
                    <div class="tm-input-wrap" x-data="{ show: false }">
                        <input
                            id="at-password-confirmation"
                            name="password_confirmation"
                            x-bind:type="show ? 'text' : 'password'"
                            wire:model="createData.password_confirmation"
                            autocomplete="new-password"
                            x-on:blur="onFieldBlur('password_confirmation', $event)"
                            x-on:input="onFieldInput('password_confirmation', $event)"
                            class="tm-input tm-input--password @error('createData.password_confirmation') is-invalid @enderror"
                            {!! \App\Core\Support\FormFieldA11y::toHtml('createData.password_confirmation', $errors) !!}
                            x-bind:class="{ 'is-invalid': fieldInvalid('password_confirmation') }"
                        />
                        <button
                            type="button"
                            class="tm-input-toggle"
                            x-on:click="show = !show"
                            x-bind:aria-label="show ? 'Hide password' : 'Show password'"
                            x-bind:aria-pressed="show.toString()"
                            title="Show or hide password"
                        >
                            <svg x-show="!show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                            </svg>
                            <svg x-show="show" x-cloak viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                            </svg>
                        </button>
                    </div>
                    <x-form-field-error field="password_confirmation" wire-key="createData.password_confirmation" />
                </div>
            </div>
        </div>

        <div class="tm-divider"></div>

        <div class="tm-section">
            <p class="tm-section__title">Subscription</p>
            <div class="tm-grid">
                <div class="tm-field">
                    <label for="at-plan" class="tm-label">
                        Plan <span class="tm-required">*</span>
                    </label>
                    <select
                        id="at-plan"
                        name="plan_id"
                        required
                        wire:model="createData.plan_id"
                        x-on:blur="onFieldBlur('plan_id', $event)"
                        x-on:change="onFieldInput('plan_id', $event); onFieldBlur('plan_id', $event); onPlanChange($event.target.value)"
                        class="tm-input @error('createData.plan_id') is-invalid @enderror"
                        {!! \App\Core\Support\FormFieldA11y::toHtml('createData.plan_id', $errors) !!}
                        x-bind:class="{ 'is-invalid': fieldInvalid('plan_id') }"
                    >
                        <option value="" disabled @selected($createData['plan_id'] === '')>Select plan…</option>
                        @foreach ($this->selectableSubscriptionPlans as $plan)
                            <option value="{{ $plan->id }}">
                                {{ ucfirst($plan->name) }} — ${{ number_format((float) $plan->price, 0) }} / mo
                            </option>
                        @endforeach
                    </select>
                    <x-form-field-error field="plan_id" wire-key="createData.plan_id" />
                </div>

                <div class="tm-field">
                    <label for="at-duration" class="tm-label">
                        Duration <span class="tm-required">*</span>
                    </label>
                    <select
                        id="at-duration"
                        name="duration_months"
                        required
                        x-model="durationValue"
                        x-bind:disabled="!selectedPlanId"
                        x-on:blur="onFieldBlur('duration_months', $event)"
                        x-on:change="onFieldInput('duration_months', $event); onFieldBlur('duration_months', $event)"
                        class="tm-input @error('createData.duration_months') is-invalid @enderror"
                        {!! \App\Core\Support\FormFieldA11y::toHtml('createData.duration_months', $errors) !!}
                        x-bind:class="{ 'is-invalid': fieldInvalid('duration_months') }"
                    >
                        <option value="" disabled x-text="selectedPlanId ? 'Select duration…' : 'Choose a plan first…'"></option>
                        <template x-for="opt in availableDurations" :key="opt.value">
                            <option :value="opt.value" x-text="opt.label"></option>
                        </template>
                    </select>
                    <x-form-field-error field="duration_months" wire-key="createData.duration_months" />
                </div>

                {{-- Custom terms: admin-defined duration and one-off discount for this therapist --}}
                <div class="tm-field tm-field--full" x-show="isCustomDuration(durationValue)" x-cloak>
                    <div class="at-custom-terms">
                        <div class="at-custom-terms__field">
                            <label for="at-custom-months" class="tm-label">
                                Custom duration <span class="tm-required">*</span>
                            </label>
                            <select
                                id="at-custom-months"
                                class="tm-input"
                                x-model="customMonths"
                            >
                                <template x-for="month in customMonthOptions()" :key="month">
                                    <option :value="String(month)" x-text="month === 1 ? '1 month' : month + ' months'"></option>
                                </template>
                            </select>
                            <p class="tm-hint">Any length from 1 to 12 months, regardless of the plan's billing periods.</p>
                        </div>

                        <div class="at-custom-terms__field">
                            <label for="at-custom-percent" class="tm-label">Custom discount</label>
                            <div class="at-custom-terms__percent">
                                <input
                                    id="at-custom-percent"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="1"
                                    class="tm-input"
                                    x-model="customPercent"
                                />
                                <span class="at-custom-terms__suffix">%</span>
                            </div>
                            <p class="tm-hint">Applies to this therapist only. Leave at 0 for no discount.</p>
                        </div>
                    </div>
                    <p class="at-estimate" x-show="estimatedTotal() !== null" x-cloak>
                        Estimated total: <strong x-text="'$' + formatMoney(estimatedTotal())"></strong>
                    </p>
                </div>

                {{-- Discount: only rendered when the chosen plan has an active discount covering the selected period --}}
                <div class="tm-field tm-field--full" x-show="catalogDiscountAvailable()" x-cloak>
                    <label class="tm-label">Discount</label>
                    <div class="at-discount">
                        <div class="at-discount__info">
                            <span class="at-discount__desc" x-text="planDiscount?.desc"></span>
                            <span class="at-discount__hint">Toggle to include this discount in the subscription price.</span>
                        </div>
                        <label class="at-switch">
                            <input type="checkbox" class="at-switch__input" x-model="includeDiscount" x-bind:disabled="!selectedPlanId">
                            <span class="at-switch__track" aria-hidden="true"><span class="at-switch__thumb"></span></span>
                            <span class="at-switch__label" x-text="includeDiscount ? 'Included' : 'Not included'"></span>
                        </label>
                    </div>
                    <p class="at-estimate" x-show="estimatedTotal() !== null" x-cloak>
                        Estimated total: <strong x-text="'$' + formatMoney(estimatedTotal())"></strong>
                    </p>
                </div>

                <div class="tm-field tm-field--full" x-show="selectedPlanId && durationValue && isDaysDuration(durationValue)" x-cloak>
                    <p class="at-estimate">
                        Estimated total: <strong x-text="'$' + formatMoney(estimatedTotal())"></strong>
                    </p>
                </div>
            </div>
        </div>

        {{-- Hidden fields resolved by Alpine and read on submit --}}
        <input type="hidden" name="include_discount" x-bind:value="(catalogDiscountAvailable() && includeDiscount) ? '1' : '0'">
        <input type="hidden" name="discount_id" x-bind:value="(catalogDiscountAvailable() && includeDiscount) ? planDiscount.id : ''">
        <input type="hidden" name="custom_discount_percent" x-bind:value="isCustomDuration(durationValue) ? String(customPercent ?? 0) : ''">

        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="submitting"
                x-on:click="if (!submitting) { clearErrors(); resetSubscription(); pageScope()?.closeCreateTherapistModal?.() }"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-on:click="submitCreate()"
                x-bind:disabled="submitDisabled()"
                x-bind:aria-disabled="submitDisabled()"
            >
                <x-loading.busy-button
                    alpine-busy="submitting"
                    idle-label="Create therapist"
                    busy-label="Creating…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
