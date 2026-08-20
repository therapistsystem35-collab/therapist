<x-form-modal
    title="Create exercise"
    subtitle="Create and organize exercises for your therapist library."
    alpine-show="createModalOpen"
    alpine-close-method="createExerciseDraftAccidentalClose($wire)"
    lock-when="createSubmitting"
    dialog-id="create-physio-exercise"
    overlay-class="exercise-create-overlay"
    modal-class="exercise-create-modal"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (createSubmitting) return;
            if (! $el.reportValidity()) return;
            createSubmitting = true;
            $wire.submitCreateExercise().finally(() => { createSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="createExercise" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="createSubmitting"
            x-on:input.debounce.400ms="createExerciseDraftQueueSave($wire)"
            x-on:change="createExerciseDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Exercise details</p>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="physio-exercise-name" class="tm-label">Name <span class="tm-required">*</span></label>
                        <input
                            id="physio-exercise-name"
                            type="text"
                            maxlength="255"
                            required
                            wire:model.live.debounce.400ms="createData.name"
                            class="tm-input @error('createData.name') is-invalid @enderror"
                            placeholder="Exercise name"
                        />
                        @error('createData.name') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="physio-exercise-desc" class="tm-label">Description</label>
                        <textarea
                            id="physio-exercise-desc"
                            rows="3"
                            maxlength="5000"
                            wire:model.live.debounce.400ms="createData.desc"
                            class="tm-input @error('createData.desc') is-invalid @enderror"
                            placeholder="Short description"
                        ></textarea>
                        @error('createData.desc') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="physio-exercise-target" class="tm-label">Target muscle</label>
                        <select
                            id="physio-exercise-target"
                            wire:model.live.debounce.400ms="createData.target_munscle"
                            class="tm-input @error('createData.target_munscle') is-invalid @enderror"
                        >
                            <option value="Not specified">Not specified</option>
                            @foreach ($this->getTargetMuscleOptions() as $targetMuscleOption)
                                <option value="{{ $targetMuscleOption['value'] }}">{{ $targetMuscleOption['label'] }}</option>
                            @endforeach
                        </select>
                        @error('createData.target_munscle') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="physio-exercise-equipment" class="tm-label">Equipment</label>
                        <input
                            id="physio-exercise-equipment"
                            type="text"
                            maxlength="255"
                            wire:model.live.debounce.400ms="createData.equipment_needed"
                            class="tm-input @error('createData.equipment_needed') is-invalid @enderror"
                            placeholder="e.g. Resistance band"
                        />
                        @error('createData.equipment_needed') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="physio-exercise-body" class="tm-label">Body area</label>
                        <select
                            id="physio-exercise-body"
                            wire:model.live.debounce.400ms="createData.body_area"
                            class="tm-input @error('createData.body_area') is-invalid @enderror"
                        >
                            <option value="Not specified">Not specified</option>
                            @foreach ($this->getBodyAreaOptions() as $bodyAreaOption)
                                <option value="{{ $bodyAreaOption['value'] }}">{{ $bodyAreaOption['label'] }}</option>
                            @endforeach
                        </select>
                        @error('createData.body_area') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="physio-exercise-difficulty" class="tm-label">Difficulty <span class="tm-required">*</span></label>
                        <select
                            id="physio-exercise-difficulty"
                            required
                            wire:model.live.debounce.400ms="createData.difficulety_klevel"
                            class="tm-input @error('createData.difficulety_klevel') is-invalid @enderror"
                        >
                            <option value="Not specified">Not specified</option>
                            @foreach ($this->getDifficultyLevelOptions() as $difficultyOption)
                                <option value="{{ $difficultyOption['value'] }}">{{ $difficultyOption['label'] }}</option>
                            @endforeach
                        </select>
                        @error('createData.difficulety_klevel') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="physio-exercise-instructions" class="tm-label">Instructions</label>
                        <textarea
                            id="physio-exercise-instructions"
                            rows="5"
                            maxlength="65000"
                            wire:model.live.debounce.400ms="createData.instructions"
                            class="tm-input @error('createData.instructions') is-invalid @enderror"
                            placeholder="Therapist instructions"
                        ></textarea>
                        @error('createData.instructions') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="physio-exercise-video-url" class="tm-label">Video URL</label>
                        <input
                            id="physio-exercise-video-url"
                            type="url"
                            maxlength="2048"
                            wire:model.live.debounce.400ms="createData.video_url"
                            class="tm-input @error('createData.video_url') is-invalid @enderror"
                            placeholder="https://…"
                        />
                        @error('createData.video_url') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <x-loading.upload-progress>
                            <label for="physio-exercise-attachments" class="tm-label">Attachments</label>
                            <input
                                id="physio-exercise-attachments"
                                type="file"
                                multiple
                                accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                                class="tm-input tm-input--file @error('createDocuments') is-invalid @enderror @error('createDocuments.*') is-invalid @enderror"
                                wire:model="createDocuments"
                            />
                            @error('createDocuments') <span class="tm-error">{{ $message }}</span> @enderror
                            @error('createDocuments.*') <span class="tm-error">{{ $message }}</span> @enderror
                            <p class="tm-hint">Optional · PDF, JPEG, PNG, or WebP — max 5 files, 25 MB each</p>
                            <p class="tm-hint" x-show="createExerciseDraftRestored && createExerciseDraftHadAttachments" x-cloak>
                                Previous attachment selections could not be restored. Please re-attach them before saving.
                            </p>
                        </x-loading.upload-progress>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label class="tm-label" for="physio-exercise-active">Status</label>
                        <label class="exercise-toggle" for="physio-exercise-active">
                            <input id="physio-exercise-active" type="checkbox" wire:model.live.debounce.400ms="createData.is_active" />
                            <span class="exercise-toggle-track" aria-hidden="true"></span>
                            <span class="exercise-toggle-label">{{ $createData['is_active'] ? 'Active' : 'Inactive' }}</span>
                        </label>
                        @error('createData.is_active') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="createSubmitting"
                x-on:click="if (!createSubmitting) createExerciseDraftCancel($wire)"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="createSubmitting">
                <x-loading.busy-button alpine-busy="createSubmitting" idle-label="Create exercise" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
