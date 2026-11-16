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
            <label for="el-phone" class="tm-label">
                Phone
                <span class="tm-hint">E.164, e.g. +96170123456</span>
            </label>
            <input
                id="el-phone"
                name="phone"
                type="tel"
                class="tm-input"
                x-model="editDraft.phone"
                x-bind:class="{ 'is-invalid': editErrors.phone }"
                pattern="\+[1-9]\d{6,14}"
                autocomplete="off"
            />
            <span class="tm-error" x-show="editErrors.phone" x-text="editErrors.phone" x-cloak></span>
        </div>

        <div class="tm-field">
            <label for="el-instagram-handle" class="tm-label">
                Instagram
                <span class="tm-hint">Handle or profile link</span>
            </label>
            <input
                id="el-instagram-handle"
                name="instagram_handle"
                type="text"
                class="tm-input"
                x-model="editDraft.instagram_handle"
                x-bind:class="{ 'is-invalid': editErrors.instagram_handle }"
                placeholder="@clinic.name"
                maxlength="200"
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
            />
            <span class="tm-error" x-show="editErrors.instagram_handle" x-text="editErrors.instagram_handle" x-cloak></span>
        </div>

        <div class="tm-field">
            <label for="el-email" class="tm-label">
                Email
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="el-email"
                name="email"
                type="email"
                class="tm-input"
                x-model="editDraft.email"
                x-bind:class="{ 'is-invalid': editErrors.email }"
                placeholder="clinic@example.com"
                maxlength="254"
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
            />
            <span class="tm-error" x-show="editErrors.email" x-text="editErrors.email" x-cloak></span>
        </div>

        <div class="tm-field">
            <label for="el-website" class="tm-label">
                Website
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="el-website"
                name="website"
                type="text"
                class="tm-input"
                x-model="editDraft.website"
                x-bind:class="{ 'is-invalid': editErrors.website }"
                inputmode="url"
                placeholder="https://example.com"
                maxlength="500"
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
            />
            <span class="tm-error" x-show="editErrors.website" x-text="editErrors.website" x-cloak></span>
        </div>
    </div>
</section>

<section class="tm-section">
    <h3 class="tm-section__title">Lead</h3>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="el-name" class="tm-label">
                Name <span class="tm-required">*</span>
            </label>
            <input
                id="el-name"
                name="name"
                type="text"
                class="tm-input"
                x-model="editDraft.name"
                x-bind:class="{ 'is-invalid': editErrors.name }"
                placeholder="Dr. Jane Smith"
                required
                minlength="1"
                maxlength="255"
                autocomplete="name"
            />
            <span class="tm-error" x-show="editErrors.name" x-text="editErrors.name" x-cloak></span>
        </div>

        <div class="tm-field">
            <label for="el-type" class="tm-label">
                Type
                <span class="tm-hint">Optional</span>
            </label>
            <select
                id="el-type"
                name="type"
                class="tm-input"
                x-model="editDraft.type"
                x-bind:class="{ 'is-invalid': editErrors.type }"
            >
                <option value="">Not specified</option>
                @foreach (TherapistLeadType::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <span class="tm-error" x-show="editErrors.type" x-text="editErrors.type" x-cloak></span>
        </div>

        <div class="tm-field">
            <label for="el-status" class="tm-label">
                Status <span class="tm-required">*</span>
            </label>
            <select
                id="el-status"
                name="status"
                class="tm-input"
                x-model="editDraft.status"
                x-bind:class="{ 'is-invalid': editErrors.status }"
                required
            >
                @foreach (TherapistLeadStatus::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <span class="tm-error" x-show="editErrors.status" x-text="editErrors.status" x-cloak></span>
        </div>

        <div class="tm-field">
            <label for="el-source" class="tm-label">
                Source
                <span class="tm-hint">Optional</span>
            </label>
            <select
                id="el-source"
                name="source"
                class="tm-input"
                x-model="editDraft.source"
                x-bind:class="{ 'is-invalid': editErrors.source }"
            >
                <option value="">Not specified</option>
                @foreach (TherapistLeadSource::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <span class="tm-error" x-show="editErrors.source" x-text="editErrors.source" x-cloak></span>
        </div>
    </div>
</section>

<section class="tm-section">
    <h3 class="tm-section__title">Location</h3>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="el-city" class="tm-label">
                City
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="el-city"
                name="city"
                type="text"
                class="tm-input"
                x-model="editDraft.city"
                x-bind:class="{ 'is-invalid': editErrors.city }"
                maxlength="120"
            />
            <span class="tm-error" x-show="editErrors.city" x-text="editErrors.city" x-cloak></span>
        </div>

        <div class="tm-field">
            <label for="el-region" class="tm-label">
                Region
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="el-region"
                name="region"
                type="text"
                class="tm-input"
                x-model="editDraft.region"
                x-bind:class="{ 'is-invalid': editErrors.region }"
                maxlength="120"
            />
            <span class="tm-error" x-show="editErrors.region" x-text="editErrors.region" x-cloak></span>
        </div>
    </div>
</section>

<section class="tm-section">
    <h3 class="tm-section__title">Pipeline</h3>
    <div class="tm-grid">
        <div class="tm-field">
            <label for="el-follow-up-date" class="tm-label">
                Follow-up date
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="el-follow-up-date"
                name="follow_up_date"
                type="date"
                class="tm-input"
                x-model="editDraft.follow_up_date"
                x-bind:class="{ 'is-invalid': editErrors.follow_up_date }"
            />
            <span class="tm-error" x-show="editErrors.follow_up_date" x-text="editErrors.follow_up_date" x-cloak></span>
        </div>

        <div class="tm-field">
            <label for="el-found-at" class="tm-label">
                Found on
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="el-found-at"
                name="found_at"
                type="date"
                class="tm-input"
                x-model="editDraft.found_at"
                x-bind:class="{ 'is-invalid': editErrors.found_at }"
            />
            <span class="tm-error" x-show="editErrors.found_at" x-text="editErrors.found_at" x-cloak></span>
        </div>

        <div class="tm-field">
            <label for="el-followers" class="tm-label">
                Followers
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="el-followers"
                name="followers"
                type="number"
                class="tm-input"
                x-model="editDraft.followers"
                x-bind:class="{ 'is-invalid': editErrors.followers }"
                min="0"
                step="1"
                inputmode="numeric"
            />
            <span class="tm-error" x-show="editErrors.followers" x-text="editErrors.followers" x-cloak></span>
        </div>
    </div>
</section>

<section class="tm-section">
    <h3 class="tm-section__title">Notes</h3>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <label for="el-notes" class="tm-label">
                Notes
                <span class="tm-hint">Optional</span>
            </label>
            <textarea
                id="el-notes"
                name="notes"
                rows="4"
                class="tm-input"
                x-model="editDraft.notes"
                x-bind:class="{ 'is-invalid': editErrors.notes }"
                maxlength="5000"
                placeholder="Conversation summary, next steps"
            ></textarea>
            <span class="tm-error" x-show="editErrors.notes" x-text="editErrors.notes" x-cloak></span>
        </div>
    </div>
</section>
