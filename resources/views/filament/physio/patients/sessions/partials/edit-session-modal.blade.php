<x-form-modal
    title="Edit Session"
    subtitle="Update the details for this treatment session."
    alpine-show="editSessionModalOpen"
    wire-reset-method="resetEditSessionForm"
    lock-when="editSessionSubmitting"
    dialog-id="session-edit"
>
    <form
        x-on:submit.prevent="
            if (editSessionSubmitting) return;
            if (! $el.reportValidity()) return;
            editSessionSubmitting = true;
            $wire.saveSession().finally(() => { editSessionSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="editSessionSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Session details</p>

                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="session-edit-date" class="tm-label">
                            Date <span class="tm-required">*</span>
                        </label>
                        <input
                            id="session-edit-date"
                            type="date"
                            required
                            wire:model.blur="sessionEdit_date"
                            class="tm-input @error('sessionEdit_date') is-invalid @enderror"
                        />
                        @error('sessionEdit_date')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-edit-duration" class="tm-label">Duration (minutes)</label>
                        <input
                            id="session-edit-duration"
                            type="number"
                            min="1"
                            max="480"
                            wire:model.blur="sessionEdit_duration"
                            class="tm-input @error('sessionEdit_duration') is-invalid @enderror"
                            placeholder="e.g. 45"
                        />
                        @error('sessionEdit_duration')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-edit-pain-before" class="tm-label">Pain before (0–10)</label>
                        <input
                            id="session-edit-pain-before"
                            type="number"
                            min="0"
                            max="10"
                            wire:model.blur="sessionEdit_pain_before"
                            class="tm-input @error('sessionEdit_pain_before') is-invalid @enderror"
                        />
                        @error('sessionEdit_pain_before')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-edit-pain-after" class="tm-label">Pain after (0–10)</label>
                        <input
                            id="session-edit-pain-after"
                            type="number"
                            min="0"
                            max="10"
                            wire:model.blur="sessionEdit_pain_after"
                            class="tm-input @error('sessionEdit_pain_after') is-invalid @enderror"
                        />
                        @error('sessionEdit_pain_after')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="session-edit-progression" class="tm-label">Progression evaluation</label>
                        <input
                            id="session-edit-progression"
                            type="text"
                            wire:model.blur="sessionEdit_progression"
                            class="tm-input @error('sessionEdit_progression') is-invalid @enderror"
                            placeholder="e.g. Improving, stable…"
                        />
                        @error('sessionEdit_progression')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="session-edit-notes" class="tm-label">Notes</label>
                        <textarea
                            id="session-edit-notes"
                            rows="4"
                            wire:model.blur="sessionEdit_notes"
                            class="tm-textarea @error('sessionEdit_notes') is-invalid @enderror"
                            placeholder="Session notes, observations…"
                        ></textarea>
                        @error('sessionEdit_notes')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="editSessionSubmitting"
                x-on:click="editSessionModalOpen = false; $wire.resetEditSessionForm()"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="editSessionSubmitting"
            >
                <x-loading.busy-button alpine-busy="editSessionSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
