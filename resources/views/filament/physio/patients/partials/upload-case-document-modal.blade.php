<x-form-modal
    title="Upload document"
    subtitle="Attach a file to this case."
    alpine-show="uploadDocModalOpen"
    alpine-close-method="uploadDocDraftAccidentalClose(document.querySelector('[data-case-assign-host]')?.__tlAssignWire ?? $wire)"
    lock-when="uploadDocSubmitting"
    dialog-id="case-upload-document"
    dirty-key="case.upload-document"
>
    {{-- Errors outside wire:ignore so Livewire morph can show them after failed submit. --}}
    @error('caseUploadFile')
        <p class="tm-error tm-error--banner" role="alert">{{ $message }}</p>
    @enderror
    @error('caseUploadCategory')
        <p class="tm-error tm-error--banner" role="alert">{{ $message }}</p>
    @enderror

    <form
        wire:ignore
        x-data="{ fileUploading: false }"
        x-on:livewire-upload-start="fileUploading = true"
        x-on:livewire-upload-finish="fileUploading = false"
        x-on:livewire-upload-error="fileUploading = false"
        x-on:submit.prevent="
            const wire = document.querySelector('[data-case-assign-host]')?.__tlAssignWire ?? $wire;
            if (uploadDocSubmitting || fileUploading) return;
            if (! wire || typeof wire.call !== 'function') return;
            if (! $el.reportValidity()) return;
            uploadDocSubmitting = true;
            wire.call('uploadCaseDocument')
                .catch(() => {})
                .finally(() => { uploadDocSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="uploadDoc" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="uploadDocSubmitting || fileUploading"
            x-on:input.debounce.400ms="uploadDocDraftQueueSave(document.querySelector('[data-case-assign-host]')?.__tlAssignWire ?? $wire)"
            x-on:change="uploadDocDraftQueueSave(document.querySelector('[data-case-assign-host]')?.__tlAssignWire ?? $wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">File details</p>

                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <x-loading.upload-progress>
                            <label for="case-upload-file" class="tm-label">
                                File <span class="tm-required">*</span>
                            </label>
                            <input
                                id="case-upload-file"
                                type="file"
                                required
                                wire:model="caseUploadFile"
                                accept=".pdf,.jpg,.jpeg,.png,.webp"
                                class="tm-input"
                            />
                            <p class="tm-hint">PDF, JPG, PNG, WebP — max 20MB</p>
                        </x-loading.upload-progress>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="case-upload-category" class="tm-label">Category</label>
                        <select
                            id="case-upload-category"
                            wire:model="caseUploadCategory"
                            class="tm-input"
                        >
                            <option value="">— Select —</option>
                            <option value="X-ray">X-ray</option>
                            <option value="MRI / CT scan">MRI / CT scan</option>
                            <option value="Lab result">Lab result</option>
                            <option value="Referral letter">Referral letter</option>
                            <option value="Insurance document">Insurance document</option>
                            <option value="Consent form">Consent form</option>
                            <option value="Progress report">Progress report</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="uploadDocSubmitting || fileUploading"
                x-on:click="if (!uploadDocSubmitting && !fileUploading) uploadDocDraftCancel(document.querySelector('[data-case-assign-host]')?.__tlAssignWire ?? $wire)"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="uploadDocSubmitting || fileUploading"
            >
                <x-loading.busy-button
                    alpine-busy="uploadDocSubmitting || fileUploading"
                    idle-label="Upload"
                    busy-label="Uploading…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
