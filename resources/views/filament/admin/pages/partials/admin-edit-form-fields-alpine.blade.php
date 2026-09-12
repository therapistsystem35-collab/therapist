<section class="tm-section">
    <h3 class="tm-section__title">Personal information</h3>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="ea-first-name" class="tm-label">
                First name <span class="tm-required">*</span>
            </label>
            <input
                id="ea-first-name"
                name="first_name"
                type="text"
                class="tm-input @error('editData.first_name') is-invalid @enderror"
                x-model="editDraft.first_name"
                placeholder="Jane"
                required
                minlength="1"
                maxlength="100"
                autocomplete="given-name"
                x-name-capitalize
            />
            @error('editData.first_name')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="ea-last-name" class="tm-label">
                Last name <span class="tm-required">*</span>
            </label>
            <input
                id="ea-last-name"
                name="last_name"
                type="text"
                class="tm-input @error('editData.last_name') is-invalid @enderror"
                x-model="editDraft.last_name"
                placeholder="Doe"
                required
                minlength="1"
                maxlength="100"
                autocomplete="family-name"
                x-name-capitalize
            />
            @error('editData.last_name')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="ea-middle-name" class="tm-label">
                Middle name
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="ea-middle-name"
                name="middle_name"
                type="text"
                class="tm-input @error('editData.middle_name') is-invalid @enderror"
                x-model="editDraft.middle_name"
                maxlength="100"
                autocomplete="additional-name"
                x-name-capitalize
            />
            @error('editData.middle_name')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</section>

<section class="tm-section">
    <h3 class="tm-section__title">Account credentials</h3>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="ea-email" class="tm-label">
                Email <span class="tm-required">*</span>
            </label>
            <input
                id="ea-email"
                name="email"
                type="email"
                class="tm-input @error('editData.email') is-invalid @enderror"
                x-model="editDraft.email"
                required
                maxlength="255"
                autocomplete="off"
            />
            @error('editData.email')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="ea-phone" class="tm-label">
                Phone <span class="tm-required">*</span>
                <span class="tm-hint">E.164, e.g. +96170123456</span>
            </label>
            <input
                id="ea-phone"
                name="phone"
                type="tel"
                class="tm-input @error('editData.phone') is-invalid @enderror"
                required
                autocomplete="tel"
                x-bind:value="typeof window.theralinkFormatTelInputDisplay === 'function' ? window.theralinkFormatTelInputDisplay(editDraft.phone) : editDraft.phone"
                x-on:input="
                    editDraft.phone = window.theralinkNormalizeTelCompact($event.target.value);
                    $event.target.value = window.theralinkFormatTelInputDisplay(editDraft.phone);
                "
            />
            @error('editData.phone')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="ea-password" class="tm-label">
                New password
                <span class="tm-hint">Leave blank to keep the current password</span>
            </label>
            <input
                id="ea-password"
                name="password"
                type="password"
                class="tm-input @error('editData.password') is-invalid @enderror"
                x-model="editDraft.password"
                minlength="8"
                maxlength="255"
                autocomplete="new-password"
            />
            @error('editData.password')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="ea-password-confirmation" class="tm-label">
                Confirm new password
            </label>
            <input
                id="ea-password-confirmation"
                name="password_confirmation"
                type="password"
                class="tm-input @error('editData.password_confirmation') is-invalid @enderror"
                x-model="editDraft.password_confirmation"
                minlength="8"
                maxlength="255"
                autocomplete="new-password"
                x-bind:required="editDraft.password.length > 0"
            />
            @error('editData.password_confirmation')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</section>
