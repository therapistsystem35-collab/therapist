<x-form-modal
    title="Create admin"
    subtitle="Add a new administrator account. They can sign in immediately with this password."
    alpine-show="createModalOpen"
    wire-reset-method="resetCreateForm"
    alpine-close-method="closeCreateAdminModal"
    lock-when="adminCreateSubmitting"
    dialog-id="create-admin-modal"
>
    <form x-on:submit.prevent="submitCreateAdmin($el)">
        <fieldset class="tm-form-body" x-bind:disabled="adminCreateSubmitting">
            <section class="tm-section">
                <h3 class="tm-section__title">Personal information</h3>
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="ca-first-name" class="tm-label">
                            First name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="ca-first-name"
                            name="first_name"
                            type="text"
                            class="tm-input @error('createData.first_name') is-invalid @enderror"
                            wire:model.blur="createData.first_name"
                            placeholder="Jane"
                            required
                            minlength="1"
                            maxlength="100"
                            autocomplete="given-name"
                            x-name-capitalize
                        />
                        @error('createData.first_name')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="ca-last-name" class="tm-label">
                            Last name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="ca-last-name"
                            name="last_name"
                            type="text"
                            class="tm-input @error('createData.last_name') is-invalid @enderror"
                            wire:model.blur="createData.last_name"
                            placeholder="Doe"
                            required
                            minlength="1"
                            maxlength="100"
                            autocomplete="family-name"
                            x-name-capitalize
                        />
                        @error('createData.last_name')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="ca-middle-name" class="tm-label">
                            Middle name
                            <span class="tm-hint">Optional</span>
                        </label>
                        <input
                            id="ca-middle-name"
                            name="middle_name"
                            type="text"
                            class="tm-input @error('createData.middle_name') is-invalid @enderror"
                            wire:model.blur="createData.middle_name"
                            maxlength="100"
                            autocomplete="additional-name"
                            x-name-capitalize
                        />
                        @error('createData.middle_name')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </section>

            <section class="tm-section">
                <h3 class="tm-section__title">Account credentials</h3>
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="ca-email" class="tm-label">
                            Email <span class="tm-required">*</span>
                        </label>
                        <input
                            id="ca-email"
                            name="email"
                            type="email"
                            class="tm-input @error('createData.email') is-invalid @enderror"
                            wire:model.blur="createData.email"
                            placeholder="admin@clinic.com"
                            required
                            maxlength="255"
                            autocomplete="off"
                        />
                        @error('createData.email')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="ca-phone" class="tm-label">
                            Phone <span class="tm-required">*</span>
                            <span class="tm-hint">E.164, e.g. +96170123456</span>
                        </label>
                        <input
                            id="ca-phone"
                            name="phone"
                            type="tel"
                            class="tm-input @error('createData.phone') is-invalid @enderror"
                            wire:model.blur="createData.phone"
                            placeholder="+96170123456"
                            required
                            pattern="\+[1-9]\d{6,14}"
                            maxlength="16"
                            autocomplete="tel"
                        />
                        @error('createData.phone')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="ca-password" class="tm-label">
                            Password <span class="tm-required">*</span>
                            <span class="tm-hint">At least 8 characters</span>
                        </label>
                        <input
                            id="ca-password"
                            name="password"
                            type="password"
                            class="tm-input @error('createData.password') is-invalid @enderror"
                            wire:model.blur="createData.password"
                            required
                            minlength="8"
                            maxlength="255"
                            autocomplete="new-password"
                        />
                        @error('createData.password')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="ca-password-confirmation" class="tm-label">
                            Confirm password <span class="tm-required">*</span>
                        </label>
                        <input
                            id="ca-password-confirmation"
                            name="password_confirmation"
                            type="password"
                            class="tm-input @error('createData.password_confirmation') is-invalid @enderror"
                            wire:model.blur="createData.password_confirmation"
                            required
                            minlength="8"
                            maxlength="255"
                            autocomplete="new-password"
                        />
                        @error('createData.password_confirmation')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </section>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="adminCreateSubmitting"
                x-on:click="closeCreateAdminModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="adminCreateSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="adminCreateSubmitting"
                    idle-label="Create admin"
                    busy-label="Creating…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
