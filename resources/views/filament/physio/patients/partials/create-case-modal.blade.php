<x-form-modal
    title="New case"
    subtitle="Create a new injury or rehabilitation case for this patient."
    alpine-show="createCaseModalOpen"
    wire-reset-method="resetCreateCaseForm"
    lock-when="createCaseSubmitting"
    dialog-id="create-patient-case"
>
    <form
        x-on:submit.prevent="
            if (createCaseSubmitting) return;
            if (! $el.reportValidity()) return;
            createCaseSubmitting = true;
            $wire.createCase().finally(() => { createCaseSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="createCaseSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Case details</p>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="case-title" class="tm-label">Case title <span class="tm-required">*</span></label>
                        <input
                            id="case-title"
                            type="text"
                            required
                            wire:model.blur="caseForm.title"
                            class="tm-input @error('caseForm.title') is-invalid @enderror"
                            placeholder="e.g. Left knee rehabilitation"
                        />
                        @error('caseForm.title') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="case-body-area" class="tm-label">Body area <span class="tm-required">*</span></label>
                        <select
                            id="case-body-area"
                            required
                            wire:model.blur="caseForm.body_area"
                            class="tm-input @error('caseForm.body_area') is-invalid @enderror"
                        >
                            <option value="">Select body area</option>
                            @foreach (['Neck', 'Shoulder', 'Elbow', 'Wrist', 'Hand', 'Upper Back', 'Lower Back', 'Hip', 'Knee', 'Ankle', 'Foot', 'Other'] as $bodyArea)
                                <option value="{{ $bodyArea }}">{{ $bodyArea }}</option>
                            @endforeach
                        </select>
                        @error('caseForm.body_area') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="case-severity" class="tm-label">Severity</label>
                        <select
                            id="case-severity"
                            wire:model.blur="caseForm.severity"
                            class="tm-input @error('caseForm.severity') is-invalid @enderror"
                        >
                            <option value="">—</option>
                            <option value="mild">Mild</option>
                            <option value="moderate">Moderate</option>
                            <option value="severe">Severe</option>
                        </select>
                        @error('caseForm.severity') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="case-injury-type" class="tm-label">Case type / injury type</label>
                        <input
                            id="case-injury-type"
                            type="text"
                            wire:model.blur="caseForm.injury_type"
                            class="tm-input @error('caseForm.injury_type') is-invalid @enderror"
                            placeholder="e.g. ACL tear"
                        />
                        @error('caseForm.injury_type') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="case-injury-date" class="tm-label">Case date</label>
                        <input
                            id="case-injury-date"
                            type="date"
                            wire:model.blur="caseForm.injury_date"
                            class="tm-input @error('caseForm.injury_date') is-invalid @enderror"
                        />
                        @error('caseForm.injury_date') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="case-cause" class="tm-label">Cause</label>
                        <input
                            id="case-cause"
                            type="text"
                            wire:model.blur="caseForm.cause"
                            class="tm-input @error('caseForm.cause') is-invalid @enderror"
                            placeholder="e.g. Sports injury"
                        />
                        @error('caseForm.cause') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="case-diagnose" class="tm-label">Diagnosis</label>
                        <textarea
                            id="case-diagnose"
                            rows="3"
                            wire:model.blur="caseForm.diagnose"
                            class="tm-input @error('caseForm.diagnose') is-invalid @enderror"
                            placeholder="Clinical diagnosis"
                        ></textarea>
                        @error('caseForm.diagnose') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="case-notes" class="tm-label">Notes</label>
                        <textarea
                            id="case-notes"
                            rows="3"
                            wire:model.blur="caseForm.notes"
                            class="tm-input @error('caseForm.notes') is-invalid @enderror"
                            placeholder="Additional notes"
                        ></textarea>
                        @error('caseForm.notes') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="createCaseSubmitting"
                x-on:click="if (!createCaseSubmitting) { createCaseModalOpen = false; $wire.resetCreateCaseForm(); }"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="createCaseSubmitting">
                <span x-show="! createCaseSubmitting">Create case</span>
                <span x-show="createCaseSubmitting" x-cloak>Creating…</span>
            </button>
        </div>
    </form>
</x-form-modal>
