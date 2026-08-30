<x-form-modal
    title="Edit Session"
    subtitle="Update the details for this treatment session."
    alpine-show="editSessionModalOpen"
    alpine-close-method="editSessionDraftAccidentalClose($wire)"
    lock-when="editSessionSubmitting"
    dialog-id="session-edit"
    teleport
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (editSessionSubmitting) return;
            if (! $el.reportValidity()) return;
            editSessionSubmitting = true;
            $wire.saveSession().finally(() => { editSessionSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="editSession" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="editSessionSubmitting"
            x-on:input.debounce.400ms="editSessionDraftQueueSave($wire)"
            x-on:change="editSessionDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Session details</p>

                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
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

                    <div class="tm-field tm-field--full">
                        <label for="session-edit-notes" class="tm-label">Notes</label>
                        <textarea
                            id="session-edit-notes"
                            rows="4"
                            maxlength="5000"
                            wire:model.blur="sessionEdit_notes"
                            class="tm-input tm-input--textarea @error('sessionEdit_notes') is-invalid @enderror"
                            placeholder="Session notes, observations…"
                        ></textarea>
                        @error('sessionEdit_notes')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="session-edit-feedback" class="tm-label">Feedback</label>
                        <textarea
                            id="session-edit-feedback"
                            rows="4"
                            maxlength="5000"
                            wire:model.blur="sessionEdit_feedback"
                            class="tm-input tm-input--textarea @error('sessionEdit_feedback') is-invalid @enderror"
                            placeholder="Patient feedback, response to treatment…"
                        ></textarea>
                        @error('sessionEdit_feedback')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="session-edit-treatment" class="tm-label">Treatment</label>
                        <textarea
                            id="session-edit-treatment"
                            rows="4"
                            maxlength="5000"
                            wire:model.blur="sessionEdit_treatment"
                            class="tm-input tm-input--textarea @error('sessionEdit_treatment') is-invalid @enderror"
                            placeholder="Treatment provided, techniques used, plan adjustments…"
                        ></textarea>
                        @error('sessionEdit_treatment')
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
                x-on:click="if (!editSessionSubmitting) editSessionDraftCancel($wire)"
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
