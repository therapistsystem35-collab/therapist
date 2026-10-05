@php($legacyChoices = $this->legacyChoices())
<x-form-modal
    title="Edit exercise"
    subtitle="Update this exercise in your therapist library."
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditModalPatternA"
    lock-when="editSubmitting"
    dialog-id="physio-edit-exercise-details"
>
    <form x-on:submit.prevent="submitEditModalPatternA($el)">
        <fieldset class="tm-form-body" x-bind:disabled="editSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Exercise details</p>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="physio-edit-exercise-name" class="tm-label">Name <span class="tm-required">*</span></label>
                        <input
                            id="physio-edit-exercise-name"
                            type="text"
                            required
                            maxlength="255"
                            class="tm-input @error('editData.name') is-invalid @enderror"
                            wire:model.blur="editData.name"
                            x-name-capitalize
                        />
                        @error('editData.name') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="physio-edit-exercise-desc" class="tm-label">Description</label>
                        <textarea
                            id="physio-edit-exercise-desc"
                            rows="3"
                            maxlength="5000"
                            class="tm-input @error('editData.desc') is-invalid @enderror"
                            wire:model.blur="editData.desc"
                        ></textarea>
                        @error('editData.desc') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="physio-edit-exercise-target" class="tm-label">Target muscle</label>
                        <select
                            id="physio-edit-exercise-target"
                            class="tm-input @error('editData.target_munscle') is-invalid @enderror"
                            wire:model.blur="editData.target_munscle"
                        >
                            <option value="Not specified">Not specified</option>
                            @foreach ($this->getTargetMuscleOptions() as $targetMuscleOption)
                                <option value="{{ $targetMuscleOption['value'] }}">{{ $targetMuscleOption['label'] }}</option>
                            @endforeach
                            @isset($legacyChoices['target_munscle'])
                                <option value="{{ $legacyChoices['target_munscle'] }}">{{ $legacyChoices['target_munscle'] }}</option>
                            @endisset
                        </select>
                        @error('editData.target_munscle') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="physio-edit-exercise-equipment" class="tm-label">Equipment</label>
                        <input
                            id="physio-edit-exercise-equipment"
                            type="text"
                            maxlength="255"
                            class="tm-input @error('editData.equipment_needed') is-invalid @enderror"
                            wire:model.blur="editData.equipment_needed"
                        />
                        @error('editData.equipment_needed') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="physio-edit-exercise-body" class="tm-label">Body area</label>
                        <select
                            id="physio-edit-exercise-body"
                            class="tm-input @error('editData.body_area') is-invalid @enderror"
                            wire:model.blur="editData.body_area"
                        >
                            <option value="Not specified">Not specified</option>
                            @foreach ($this->getBodyAreaOptions() as $bodyAreaOption)
                                <option value="{{ $bodyAreaOption['value'] }}">{{ $bodyAreaOption['label'] }}</option>
                            @endforeach
                            @isset($legacyChoices['body_area'])
                                <option value="{{ $legacyChoices['body_area'] }}">{{ $legacyChoices['body_area'] }}</option>
                            @endisset
                        </select>
                        @error('editData.body_area') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="physio-edit-exercise-difficulty" class="tm-label">Difficulty <span class="tm-required">*</span></label>
                        <select
                            id="physio-edit-exercise-difficulty"
                            required
                            class="tm-input @error('editData.difficulety_klevel') is-invalid @enderror"
                            wire:model.blur="editData.difficulety_klevel"
                        >
                            <option value="Not specified">Not specified</option>
                            @foreach ($this->getDifficultyLevelOptions() as $difficultyOption)
                                <option value="{{ $difficultyOption['value'] }}">{{ $difficultyOption['label'] }}</option>
                            @endforeach
                            @isset($legacyChoices['difficulety_klevel'])
                                <option value="{{ $legacyChoices['difficulety_klevel'] }}">{{ $legacyChoices['difficulety_klevel'] }}</option>
                            @endisset
                        </select>
                        @error('editData.difficulety_klevel') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="physio-edit-exercise-instructions" class="tm-label">Instructions</label>
                        <textarea
                            id="physio-edit-exercise-instructions"
                            rows="5"
                            maxlength="65000"
                            class="tm-input @error('editData.instructions') is-invalid @enderror"
                            wire:model.blur="editData.instructions"
                        ></textarea>
                        @error('editData.instructions') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="physio-edit-exercise-video-url" class="tm-label">Video URL</label>
                        <input
                            id="physio-edit-exercise-video-url"
                            type="url"
                            maxlength="2048"
                            class="tm-input @error('editData.video_url') is-invalid @enderror"
                            wire:model.blur="editData.video_url"
                            placeholder="https://…"
                        />
                        @error('editData.video_url') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label class="tm-label" for="physio-edit-exercise-active">Status</label>
                        <label class="exercise-toggle" for="physio-edit-exercise-active">
                            <input id="physio-edit-exercise-active" type="checkbox" wire:model.blur="editData.is_active" />
                            <span class="exercise-toggle-track" aria-hidden="true"></span>
                            <span class="exercise-toggle-label">{{ !empty($editData['is_active']) ? 'Active' : 'Inactive' }}</span>
                        </label>
                        @error('editData.is_active') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="editSubmitting" x-on:click="closeEditModalPatternA()">Cancel</button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="editSubmitting">
                <x-loading.busy-button
                    alpine-busy="editSubmitting"
                    idle-label="Save changes"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
