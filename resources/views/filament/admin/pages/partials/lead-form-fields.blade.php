<section class="tm-section">
    <h3 class="tm-section__title">Lead details</h3>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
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

        <div class="tm-field tm-field--full">
            <label for="cl-phone" class="tm-label">
                Phone <span class="tm-required">*</span>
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
                @foreach (\App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus::options() as $value => $label)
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
                @foreach (\App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            @error('createData.source')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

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
                placeholder="Conversation summary, next steps…"
            ></textarea>
            @error('createData.notes')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</section>
