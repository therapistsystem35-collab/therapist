<x-form-modal
    title="Upload document"
    subtitle="Attach a file to this case."
    alpine-show="uploadDocModalOpen"
    alpine-close-method="uploadDocDraftAccidentalClose($wire)"
    lock-when="uploadDocSubmitting"
    dialog-id="case-upload-document"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (uploadDocSubmitting) return;
            if (! $el.reportValidity()) return;
            uploadDocSubmitting = true;
            $wire.uploadCaseDocument().finally(() => { uploadDocSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="uploadDoc" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="uploadDocSubmitting"
            x-on:input.debounce.400ms="uploadDocDraftQueueSave($wire)"
            x-on:change="uploadDocDraftQueueSave($wire)"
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
                                class="tm-input @error('caseUploadFile') is-invalid @enderror"
                            />
                            @error('caseUploadFile')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                            <p class="tm-hint">PDF, JPG, PNG — max 20MB</p>
                        </x-loading.upload-progress>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="case-upload-category" class="tm-label">Category</label>
                        <select
                            id="case-upload-category"
                            wire:model="caseUploadCategory"
                            class="tm-input @error('caseUploadCategory') is-invalid @enderror"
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
                        @error('caseUploadCategory')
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
                x-bind:disabled="uploadDocSubmitting"
                x-on:click="if (!uploadDocSubmitting) uploadDocDraftCancel($wire)"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="uploadDocSubmitting"
            >
                <x-loading.busy-button alpine-busy="uploadDocSubmitting" idle-label="Upload" busy-label="Uploading…" />
            </button>
        </div>
    </form>
</x-form-modal>
