@php
    use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
    use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
    use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
@endphp
<section class="tm-section">
    <h3 class="tm-section__title">Contact</h3>
    <p class="tm-hint tm-hint--section">Enter at least one of phone number, Instagram handle or email address.</p>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="cl-phone" class="tm-label">
                Phone
                <span class="tm-hint">E.164, e.g. +96170123456</span>
            </label>
            <x-phone-country-input
                id="cl-phone"
                model="createData.phone"
                :value="$createData['phone'] ?? ''"
                class="tm-input @error('createData.phone') is-invalid @enderror"
                blur
            />
            @error('createData.phone')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="cl-instagram" class="tm-label">
                Instagram
                <span class="tm-hint">Handle or profile link</span>
            </label>
            <input
                id="cl-instagram"
                name="instagram_handle"
                type="text"
                class="tm-input @error('createData.instagram_handle') is-invalid @enderror"
                wire:model.blur="createData.instagram_handle"
                placeholder="@clinic.name"
                maxlength="200"
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
            />
            @error('createData.instagram_handle')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="cl-email" class="tm-label">
                Email
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="cl-email"
                name="email"
                type="email"
                class="tm-input @error('createData.email') is-invalid @enderror"
                wire:model.blur="createData.email"
                placeholder="clinic@example.com"
                maxlength="254"
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
            />
            @error('createData.email')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="cl-website" class="tm-label">
                Website
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="cl-website"
                name="website"
                type="text"
                inputmode="url"
                class="tm-input @error('createData.website') is-invalid @enderror"
                wire:model.blur="createData.website"
                placeholder="https://example.com"
                maxlength="500"
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
            />
            @error('createData.website')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</section>

<section class="tm-section">
    <h3 class="tm-section__title">Lead</h3>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="cl-name" class="tm-label">
                Name <span class="tm-required">*</span>
            </label>
            <input
                id="cl-name"
                name="name"
                type="text"
                class="tm-input @error('createData.name') is-invalid @enderror"
                wire:model.blur="createData.name"
                placeholder="Dr. Jane Smith"
                required
                minlength="1"
                maxlength="255"
                autocomplete="name"
            />
            @error('createData.name')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="cl-type" class="tm-label">
                Type
                <span class="tm-hint">Optional</span>
            </label>
            <select
                id="cl-type"
                name="type"
                class="tm-input @error('createData.type') is-invalid @enderror"
                wire:model.blur="createData.type"
            >
                <option value="">Not specified</option>
                @foreach (TherapistLeadType::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            @error('createData.type')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="cl-status" class="tm-label">
                Status <span class="tm-required">*</span>
            </label>
            <select
                id="cl-status"
                name="status"
                class="tm-input @error('createData.status') is-invalid @enderror"
                wire:model.live="createData.status"
                required
            >
                @foreach (TherapistLeadStatus::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            @error('createData.status')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="cl-source" class="tm-label">
                Source
                <span class="tm-hint">Optional</span>
            </label>
            <select
                id="cl-source"
                name="source"
                class="tm-input @error('createData.source') is-invalid @enderror"
                wire:model.blur="createData.source"
            >
                <option value="">Not specified</option>
                @foreach (TherapistLeadSource::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            @error('createData.source')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</section>

<section class="tm-section">
    <h3 class="tm-section__title">Location</h3>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="cl-city" class="tm-label">
                City
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="cl-city"
                name="city"
                type="text"
                class="tm-input @error('createData.city') is-invalid @enderror"
                wire:model.blur="createData.city"
                maxlength="120"
            />
            @error('createData.city')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="cl-region" class="tm-label">
                Region
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="cl-region"
                name="region"
                type="text"
                class="tm-input @error('createData.region') is-invalid @enderror"
                wire:model.blur="createData.region"
                maxlength="120"
            />
            @error('createData.region')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</section>

<section class="tm-section">
    <h3 class="tm-section__title">Pipeline</h3>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="cl-follow-up" class="tm-label">
                Follow-up date
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="cl-follow-up"
                name="follow_up_date"
                type="date"
                class="tm-input @error('createData.follow_up_date') is-invalid @enderror"
                wire:model.blur="createData.follow_up_date"
            />
            @error('createData.follow_up_date')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="cl-found-at" class="tm-label">
                Found on
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="cl-found-at"
                name="found_at"
                type="date"
                class="tm-input @error('createData.found_at') is-invalid @enderror"
                wire:model.blur="createData.found_at"
            />
            @error('createData.found_at')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="cl-followers" class="tm-label">
                Followers
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="cl-followers"
                name="followers"
                type="number"
                min="0"
                step="1"
                inputmode="numeric"
                class="tm-input @error('createData.followers') is-invalid @enderror"
                wire:model.blur="createData.followers"
            />
            @error('createData.followers')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</section>

<section class="tm-section">
    <h3 class="tm-section__title">Notes</h3>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <label for="cl-notes" class="tm-label">
                Notes
                <span class="tm-hint">Optional</span>
            </label>
            <textarea
                id="cl-notes"
                name="notes"
                rows="4"
                class="tm-input @error('createData.notes') is-invalid @enderror"
                wire:model.blur="createData.notes"
                maxlength="5000"
                placeholder="Conversation summary, next steps"
            ></textarea>
            @error('createData.notes')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</section>
