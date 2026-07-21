<x-form-modal
    title="Upload attachment"
    subtitle="Add an image, PDF, or supporting document (maximum 5 files)."
    alpine-show="uploadImageModalOpen"
    wire-reset-method="resetUploadDocumentForm"
    alpine-close-method="closeUploadImageModalPatternA"
    lock-when="imageUploadSubmitting"
    dialog-id="physio-upload-exercise-image"
>
    <form x-on:submit.prevent="submitUploadImageModalPatternA($el)">
        <fieldset class="tm-form-body" x-bind:disabled="imageUploadSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Attachment</p>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="physio-upload-exercise-category" class="tm-label">Category</label>
                        <select id="physio-upload-exercise-category" wire:model="uploadCategory" class="tm-input" required>
                            <option value="image">Image</option>
                            <option value="pdf">PDF</option>
                            <option value="document">Document</option>
                        </select>
                    </div>
                    <div class="tm-field tm-field--full">
                        <x-loading.upload-progress>
                            <label for="physio-upload-exercise-image-input" class="tm-label">
                                File <span class="tm-required">*</span>
                            </label>
                            <input
                                id="physio-upload-exercise-image-input"
                                type="file"
                                required
                                accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                                class="tm-input tm-input--file @error('uploadDocument') is-invalid @enderror"
                                wire:model="uploadDocument"
                            />
                            @error('uploadDocument')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                            <p class="tm-hint">PDF, JPEG, PNG, or WebP — max 25 MB</p>
                        </x-loading.upload-progress>
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-form-footer">
            <button
                type="button"
                class="tm-btn tm-btn--ghost"
                x-bind:disabled="imageUploadSubmitting"
                x-on:click="closeUploadImageModalPatternA()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="imageUploadSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="imageUploadSubmitting"
                    idle-label="Upload"
                    busy-label="Uploading…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
