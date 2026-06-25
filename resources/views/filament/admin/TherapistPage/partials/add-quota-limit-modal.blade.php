<x-form-modal
    title="Add quota increase"
    subtitle="Record a manual increase to this therapist's limits."
    alpine-show="quotaLimitModalOpen"
    wire-reset-method="resetQuotaLimitForm"
    alpine-close-method="closeQuotaLimitModal"
    lock-when="quotaLimitSubmitting"
    dialog-id="td-ql"
>
    <form
        id="td-ql-form"
        x-data="{
            quotaType: @entangle('quotaLimitData.type').live,
            nbMin() { return this.quotaType === 'storage' ? 1 : 1; },
            nbMax() { return this.quotaType === 'storage' ? 102400 : 1000; },
            nbLabel() { return this.quotaType === 'storage' ? 'Storage to add (MB)' : 'Patients to add'; },
            nbHint() {
                return this.quotaType === 'storage'
                    ? 'Adds megabytes to the therapist storage limit (1–102400 MB per entry).'
                    : 'Adds patients to the therapist limit (1–1000 per entry).';
            },
        }"
        x-on:submit.prevent="
            if (quotaLimitSubmitting) return;
            if (!$el.reportValidity()) return;
            const wire = livewire();
            if (!wire) { return; }
            quotaLimitSubmitting = true;
            wire.submitQuotaLimit({
                type: document.getElementById('td-ql-type')?.value ?? 'patients',
                nb: document.getElementById('td-ql-nb')?.value ?? '',
                note: document.getElementById('td-ql-note')?.value ?? '',
            }).finally(() => { quotaLimitSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="quotaLimitSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Quota increase</p>
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="td-ql-type" class="tm-label">
                            Type <span class="tm-required">*</span>
                        </label>
                        <select
                            id="td-ql-type"
                            name="type"
                            required
                            wire:model.live="quotaLimitData.type"
                            class="tm-input @error('quotaLimitData.type') is-invalid @enderror"
                        >
                            <option value="patients">Patients</option>
                            <option value="storage">Storage</option>
                        </select>
                        @error('quotaLimitData.type')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="td-ql-nb" class="tm-label">
                            <span x-text="nbLabel()"></span> <span class="tm-required">*</span>
                        </label>
                        <input
                            id="td-ql-nb"
                            name="nb"
                            type="number"
                            x-bind:min="nbMin()"
                            x-bind:max="nbMax()"
                            step="1"
                            required
                            wire:model.blur="quotaLimitData.nb"
                            placeholder="e.g. 10"
                            class="tm-input @error('quotaLimitData.nb') is-invalid @enderror"
                        />
                        @error('quotaLimitData.nb')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <p class="tm-hint" x-text="nbHint()"></p>
                    </div>

                    <div class="tm-field tm-field--full" x-data="{ noteCount: 0 }">
                        <label for="td-ql-note" class="tm-label">Note</label>
                        <textarea
                            id="td-ql-note"
                            name="note"
                            rows="3"
                            maxlength="500"
                            wire:model.blur="quotaLimitData.note"
                            x-init="noteCount = $el.value.length"
                            x-on:input="noteCount = $event.target.value.length"
                            placeholder="Optional reason or internal note"
                            class="tm-input @error('quotaLimitData.note') is-invalid @enderror"
                        ></textarea>
                        @error('quotaLimitData.note')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <p class="tm-hint"><span x-text="noteCount">0</span> / 500 characters</p>
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="quotaLimitSubmitting"
                x-on:click="if (!quotaLimitSubmitting) $dispatch('close-quota-limit-modal')"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="quotaLimitSubmitting">
                <x-loading.busy-button
                    alpine-busy="quotaLimitSubmitting"
                    idle-label="Add quota"
                    busy-label="Adding…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
