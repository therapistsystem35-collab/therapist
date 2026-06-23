<x-form-modal
    title="Add subscription days"
    subtitle="Extend access without assigning a plan or discount."
    alpine-show="manualDaysModalOpen"
    wire-reset-method="resetManualDaysForm"
    alpine-close-method="closeManualDaysModal"
    lock-when="manualDaysSubmitting"
    dialog-id="td-md"
>
    <form
        id="td-md-form"
        x-on:submit.prevent="
            if (manualDaysSubmitting) return;
            if (!$el.reportValidity()) return;
            const wire = livewire();
            if (!wire) { return; }
            manualDaysSubmitting = true;
            wire.submitManualDays({
                days: document.getElementById('td-md-days')?.value ?? '',
                notes: document.getElementById('td-md-notes')?.value ?? '',
            }).finally(() => { manualDaysSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="manualDaysSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Extension</p>
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="td-md-days" class="tm-label">
                            Number of days <span class="tm-required">*</span>
                        </label>
                        <input
                            id="td-md-days"
                            name="days"
                            type="number"
                            min="1"
                            max="1000"
                            step="1"
                            required
                            wire:model.blur="manualDaysData.days"
                            placeholder="e.g. 30"
                            class="tm-input @error('manualDaysData.days') is-invalid @enderror"
                        />
                        @error('manualDaysData.days')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <p class="tm-hint">Adds days to the therapist&apos;s current subscription end date. Must be between 1 and 1000.</p>
                    </div>

                    <div class="tm-field tm-field--full" x-data="{ notesCount: 0 }">
                        <label for="td-md-notes" class="tm-label">Notes</label>
                        <textarea
                            id="td-md-notes"
                            name="notes"
                            rows="3"
                            maxlength="500"
                            wire:model.blur="manualDaysData.notes"
                            x-init="notesCount = $el.value.length"
                            x-on:input="notesCount = $event.target.value.length"
                            placeholder="Optional reason or internal note"
                            class="tm-input @error('manualDaysData.notes') is-invalid @enderror"
                        ></textarea>
                        @error('manualDaysData.notes')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <p class="tm-hint"><span x-text="notesCount">0</span> / 500 characters</p>
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="manualDaysSubmitting"
                x-on:click="if (!manualDaysSubmitting) $dispatch('close-manual-days-subscription-modal')"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="manualDaysSubmitting">
                <x-loading.busy-button
                    alpine-busy="manualDaysSubmitting"
                    idle-label="Add days"
                    busy-label="Adding…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
