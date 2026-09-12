<x-form-modal
    title="Close case"
    subtitle="Mark this case as closed and record the end date."
    alpine-show="closeCaseModalOpen"
    wire-reset-method="resetCloseCaseForm"
    lock-when="closeCaseSubmitting"
    dialog-id="close-patient-case"
>
    <form
        x-on:submit.prevent="
            if (closeCaseSubmitting) return;
            if (! $el.reportValidity()) return;
            closeCaseSubmitting = true;
            $wire.closeCase().finally(() => { closeCaseSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="closeCaseSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Closure details</p>
                <p class="text-xs text-gray-500" style="font-size:12px;margin:0 0 14px;line-height:1.5;color:var(--physio-muted);">
                    Closing a case locks sessions, documents, and assessments as read-only.
                    The patient may receive access to the case report if approved.
                </p>
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="close-case-end-date" class="tm-label">
                            End date <span class="tm-required">*</span>
                        </label>
                        <input
                            id="close-case-end-date"
                            type="date"
                            required
                            wire:model.blur="closeCaseForm_end_date"
                            class="tm-input @error('closeCaseForm_end_date') is-invalid @enderror"
                            {!! \App\Core\Support\FormFieldA11y::toHtml('closeCaseForm_end_date', $errors) !!}
                        />
                        <x-form-field-error field="end_date" wire-key="closeCaseForm_end_date" />
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="closeCaseSubmitting"
                x-on:click="if (!closeCaseSubmitting) { closeCaseModalOpen = false; $wire.resetCloseCaseForm(); }"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="closeCaseSubmitting">
                <x-loading.busy-button
                    alpine-busy="closeCaseSubmitting"
                    idle-label="Close case"
                    busy-label="Closing…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
