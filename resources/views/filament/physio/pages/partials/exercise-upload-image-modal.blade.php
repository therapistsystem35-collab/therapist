<x-form-modal
    title="Upload image"
    subtitle="Add a JPEG, PNG, or WebP image to this exercise gallery."
    alpine-show="uploadImageModalOpen"
    wire-reset-method="resetUploadImageForm"
    alpine-close-method="closeUploadImageModalPatternA"
    lock-when="imageUploadSubmitting"
    dialog-id="physio-upload-exercise-image"
>
    <form x-on:submit.prevent="submitUploadImageModalPatternA($el)">
        <fieldset class="tm-form-body" x-bind:disabled="imageUploadSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Image file</p>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <x-loading.upload-progress>
                            <label for="physio-upload-exercise-image-input" class="tm-label">
                                File <span class="tm-required">*</span>
                            </label>
                            <input
                                id="physio-upload-exercise-image-input"
                                type="file"
                                required
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                class="tm-input tm-input--file @error('uploadImage') is-invalid @enderror"
                                wire:model="uploadImage"
                            />
                            @error('uploadImage')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                            <p class="tm-hint">JPEG, PNG, or WebP — max 25 MB</p>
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
