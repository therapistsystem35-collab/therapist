<section class="tm-section">
    <h3 class="tm-section__title">Lead details</h3>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <label for="el-name" class="tm-label">
                Name <span class="tm-required">*</span>
            </label>
            <input
                id="el-name"
                name="name"
                type="text"
                class="tm-input"
                x-model="editDraft.name"
                placeholder="Dr. Jane Smith"
                required
                minlength="1"
                maxlength="255"
                autocomplete="name"
            />
        </div>

        <div class="tm-field tm-field--full">
            <label for="el-phone" class="tm-label">
                Phone <span class="tm-required">*</span>
                <span class="tm-hint">E.164, e.g. +96170123456</span>
            </label>
            <input
                id="el-phone"
                name="phone"
                type="tel"
                class="tm-input"
                x-model="editDraft.phone"
                required
                pattern="\+[1-9]\d{6,14}"
            />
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
                required
            >
                @foreach (\App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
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
            >
                <option value="">Not specified</option>
                @foreach (\App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div class="tm-field">
            <label for="el-follow-up" class="tm-label">
                Follow-up date
                <span class="tm-hint">Optional</span>
            </label>
            <input
                id="el-follow-up"
                name="follow_up_date"
                type="date"
                class="tm-input"
                x-model="editDraft.follow_up_date"
            />
        </div>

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
                maxlength="5000"
                placeholder="Conversation summary, next steps…"
            ></textarea>
        </div>
    </div>
</section>
