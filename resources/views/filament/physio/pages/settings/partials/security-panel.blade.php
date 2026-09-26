            <div class="tm-settings-workspace tm-settings-workspace--security">
                <div class="tm-settings-main tm-settings-main--narrow">
                    <article class="tm-settings-card">
            <header class="tm-settings-card__head">
                <h2 class="tm-settings-card__title">Security</h2>
                <p class="tm-settings-card__subtitle">Update your password to keep your account secure.</p>
            </header>
            <form
                class="tm-settings-card__body"
                x-data="{
                    showCurrentPassword: false,
                    showNewPassword: false,
                    showConfirmPassword: false,
                    securityNewPassword: '',
                    securityConfirmPassword: '',
                    passwordsHaveContent() {
                        return String(this.securityNewPassword || '').length > 0
                            && String(this.securityConfirmPassword || '').length > 0;
                    },
                    passwordsMatch() {
                        return String(this.securityNewPassword || '') === String(this.securityConfirmPassword || '');
                    },
                }"
                x-on:close-physio-password-confirm-modal.window="securityNewPassword = ''; securityConfirmPassword = ''"
                x-on:submit.prevent="requestPasswordChange($el)"
            >
                <div class="stg-password-stack">
                    <div class="tm-field">
                        <label for="current-password" class="tm-label">
                            Current password <span class="tm-required">*</span>
                        </label>
                        <div class="tm-input-wrap">
                            <input
                                id="current-password"
                                x-bind:type="showCurrentPassword ? 'text' : 'password'"
                                class="tm-input tm-input--password @error('formSecurity.current_password') is-invalid @enderror"
                                required
                                autocomplete="current-password"
                                wire:model.blur="formSecurity.current_password"
                            />
                            <button
                                type="button"
                                class="tm-input-toggle"
                                x-on:click="showCurrentPassword = !showCurrentPassword"
                                x-bind:aria-label="showCurrentPassword ? 'Hide password' : 'Show password'"
                                x-bind:aria-pressed="showCurrentPassword.toString()"
                                tabindex="-1"
                            >
                                <svg x-show="!showCurrentPassword" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                </svg>
                                <svg x-show="showCurrentPassword" x-cloak width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                </svg>
                            </button>
                        </div>
                        @error('formSecurity.current_password')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="new-password" class="tm-label">
                            New password <span class="tm-required">*</span>
                        </label>
                        <div class="tm-input-wrap">
                            <input
                                id="new-password"
                                x-bind:type="showNewPassword ? 'text' : 'password'"
                                class="tm-input tm-input--password @error('formSecurity.new_password') is-invalid @enderror"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                x-model="securityNewPassword"
                                wire:model.blur="formSecurity.new_password"
                            />
                            <button
                                type="button"
                                class="tm-input-toggle"
                                x-on:click="showNewPassword = !showNewPassword"
                                x-bind:aria-label="showNewPassword ? 'Hide password' : 'Show password'"
                                x-bind:aria-pressed="showNewPassword.toString()"
                                tabindex="-1"
                            >
                                <svg x-show="!showNewPassword" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                </svg>
                                <svg x-show="showNewPassword" x-cloak width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                </svg>
                            </button>
                        </div>
                        <span class="tm-hint stg-password-hint">At least 8 characters</span>
                        @error('formSecurity.new_password')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="tm-field">
                        <label for="confirm-password" class="tm-label">
                            Confirm password <span class="tm-required">*</span>
                        </label>
                        <div class="tm-input-wrap">
                            <input
                                id="confirm-password"
                                x-bind:type="showConfirmPassword ? 'text' : 'password'"
                                class="tm-input tm-input--password @error('formSecurity.confirm_password') is-invalid @enderror"
                                required
                                autocomplete="new-password"
                                x-model="securityConfirmPassword"
                                wire:model.blur="formSecurity.confirm_password"
                            />
                            <button
                                type="button"
                                class="tm-input-toggle"
                                x-on:click="showConfirmPassword = !showConfirmPassword"
                                x-bind:aria-label="showConfirmPassword ? 'Hide password' : 'Show password'"
                                x-bind:aria-pressed="showConfirmPassword.toString()"
                                tabindex="-1"
                            >
                                <svg x-show="!showConfirmPassword" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                </svg>
                                <svg x-show="showConfirmPassword" x-cloak width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                </svg>
                            </button>
                        </div>
                        <span
                            x-show="passwordsHaveContent()"
                            x-cloak
                            class="stg-password-match"
                            x-bind:class="{ 'is-match': passwordsMatch(), 'is-mismatch': ! passwordsMatch() }"
                            x-text="passwordsMatch() ? 'Passwords match' : 'Passwords do not match'"
                            aria-live="polite"
                        ></span>
                        @error('formSecurity.confirm_password')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
                <div class="tm-settings-card__actions">
                    <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                        <span class="pcd-btn__label">Change password</span>
                    </button>
                </div>
            </form>
                    </article>
                </div>
            </div>
