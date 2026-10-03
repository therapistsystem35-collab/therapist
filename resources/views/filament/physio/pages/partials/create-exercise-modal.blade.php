@php
    $createExerciseModalShow = $createExerciseModalShow ?? 'createModalOpen';
    $createExerciseModalSubmitting = $createExerciseModalSubmitting ?? 'createSubmitting';
    $createExerciseDraftPrefix = $createExerciseDraftPrefix ?? 'createExercise';
    $createExerciseDialogId = $createExerciseDialogId ?? 'create-physio-exercise';
    $createExerciseFieldIdPrefix = $createExerciseFieldIdPrefix ?? 'physio-exercise';
    $createExerciseDraftRestoredVar = $createExerciseDraftRestoredVar ?? 'createExerciseDraftRestored';
    $createExerciseDraftHadAttachmentsVar = $createExerciseDraftHadAttachmentsVar ?? 'createExerciseDraftHadAttachments';
    $createExerciseTeleport = $createExerciseTeleport ?? false;
    $createExerciseFormSyncMap = [
        '#'.$createExerciseFieldIdPrefix.'-name' => 'createData.name',
        '#'.$createExerciseFieldIdPrefix.'-desc' => 'createData.desc',
        '#'.$createExerciseFieldIdPrefix.'-target' => 'createData.target_munscle',
        '#'.$createExerciseFieldIdPrefix.'-equipment' => 'createData.equipment_needed',
        '#'.$createExerciseFieldIdPrefix.'-body' => 'createData.body_area',
        '#'.$createExerciseFieldIdPrefix.'-difficulty' => 'createData.difficulety_klevel',
        '#'.$createExerciseFieldIdPrefix.'-instructions' => 'createData.instructions',
        '#'.$createExerciseFieldIdPrefix.'-video-url' => 'createData.video_url',
        '#'.$createExerciseFieldIdPrefix.'-active' => 'createData.is_active',
    ];
@endphp
<x-form-modal
    title="Create exercise"
    subtitle="Create and organize exercises for your therapist library."
    alpine-show="{{ $createExerciseModalShow }}"
    alpine-close-method="(window.theralinkSyncMappedFormToWire?.($wire, $el.querySelector('form')), {{ $createExerciseDraftPrefix }}DraftAccidentalClose($wire))"
    lock-when="{{ $createExerciseModalSubmitting }}"
    dialog-id="{{ $createExerciseDialogId }}"
    overlay-class="exercise-create-overlay"
    modal-class="exercise-create-modal"
    :teleport="$createExerciseTeleport"
>
    <form
        wire:ignore
        data-wire-sync-map="{{ json_encode($createExerciseFormSyncMap, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) }}"
        x-on:submit.prevent="
            if ({{ $createExerciseModalSubmitting }}) return;
            if (! $el.reportValidity()) return;
            window.theralinkSyncMappedFormToWire?.($wire, $el);
            {{ $createExerciseModalSubmitting }} = true;
            $wire.submitCreateExercise().finally(() => { {{ $createExerciseModalSubmitting }} = false; });
        "
    >
        <x-modal-draft-restored prefix="{{ $createExerciseDraftPrefix }}" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="{{ $createExerciseModalSubmitting }}"
            x-on:input.debounce.400ms="{{ $createExerciseDraftPrefix }}DraftQueueSave($wire)"
            x-on:change="{{ $createExerciseDraftPrefix }}DraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Exercise details</p>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="{{ $createExerciseFieldIdPrefix }}-name" class="tm-label">Name <span class="tm-required">*</span></label>
                        <input
                            id="{{ $createExerciseFieldIdPrefix }}-name"
                            type="text"
                            maxlength="255"
                            required
                            wire:model.blur="createData.name"
                            class="tm-input @error('createData.name') is-invalid @enderror"
                            placeholder="Exercise name"
                            x-name-capitalize
                        />
                        @error('createData.name') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="{{ $createExerciseFieldIdPrefix }}-desc" class="tm-label">Description</label>
                        <textarea
                            id="{{ $createExerciseFieldIdPrefix }}-desc"
                            rows="3"
                            maxlength="5000"
                            wire:model.blur="createData.desc"
                            class="tm-input @error('createData.desc') is-invalid @enderror"
                            placeholder="Short description"
                        ></textarea>
                        @error('createData.desc') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="{{ $createExerciseFieldIdPrefix }}-target" class="tm-label">Target muscle</label>
                        <select
                            id="{{ $createExerciseFieldIdPrefix }}-target"
                            wire:model.blur="createData.target_munscle"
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
                        <label for="{{ $createExerciseFieldIdPrefix }}-equipment" class="tm-label">Equipment</label>
                        <input
                            id="{{ $createExerciseFieldIdPrefix }}-equipment"
                            type="text"
                            maxlength="255"
                            wire:model.blur="createData.equipment_needed"
                            class="tm-input @error('createData.equipment_needed') is-invalid @enderror"
                            placeholder="e.g. Resistance band"
                        />
                        @error('createData.equipment_needed') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field">
                        <label for="{{ $createExerciseFieldIdPrefix }}-body" class="tm-label">Body area</label>
                        <select
                            id="{{ $createExerciseFieldIdPrefix }}-body"
                            wire:model.blur="createData.body_area"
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
                        <label for="{{ $createExerciseFieldIdPrefix }}-difficulty" class="tm-label">Difficulty <span class="tm-required">*</span></label>
                        <select
                            id="{{ $createExerciseFieldIdPrefix }}-difficulty"
                            required
                            wire:model.blur="createData.difficulety_klevel"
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
                        <label for="{{ $createExerciseFieldIdPrefix }}-instructions" class="tm-label">Instructions</label>
                        <textarea
                            id="{{ $createExerciseFieldIdPrefix }}-instructions"
                            rows="5"
                            maxlength="65000"
                            wire:model.blur="createData.instructions"
                            class="tm-input @error('createData.instructions') is-invalid @enderror"
                            placeholder="Therapist instructions"
                        ></textarea>
                        @error('createData.instructions') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="{{ $createExerciseFieldIdPrefix }}-video-url" class="tm-label">Video URL</label>
                        <input
                            id="{{ $createExerciseFieldIdPrefix }}-video-url"
                            type="url"
                            maxlength="2048"
                            wire:model.blur="createData.video_url"
                            class="tm-input @error('createData.video_url') is-invalid @enderror"
                            placeholder="https://…"
                        />
                        @error('createData.video_url') <span class="tm-error">{{ $message }}</span> @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <x-loading.upload-progress>
                            <label for="{{ $createExerciseFieldIdPrefix }}-attachments" class="tm-label">Attachments</label>
                            <input
                                id="{{ $createExerciseFieldIdPrefix }}-attachments"
                                type="file"
                                multiple
                                accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                                class="tm-input tm-input--file @error('createDocuments') is-invalid @enderror @error('createDocuments.*') is-invalid @enderror"
                                wire:model="createDocuments"
                            />
                            @error('createDocuments') <span class="tm-error">{{ $message }}</span> @enderror
                            @error('createDocuments.*') <span class="tm-error">{{ $message }}</span> @enderror
                            <p class="tm-hint">Optional · PDF, JPEG, PNG, or WebP — max 5 files, 20 MB each</p>
                            <p
                                class="tm-hint"
                                x-show="typeof {{ $createExerciseDraftRestoredVar }} !== 'undefined' && {{ $createExerciseDraftRestoredVar }} && typeof {{ $createExerciseDraftHadAttachmentsVar }} !== 'undefined' && {{ $createExerciseDraftHadAttachmentsVar }}"
                                x-cloak
                            >
                                Previous attachment selections could not be restored. Please re-attach them before saving.
                            </p>
                        </x-loading.upload-progress>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label class="tm-label" for="{{ $createExerciseFieldIdPrefix }}-active">Status</label>
                        <label class="exercise-toggle" for="{{ $createExerciseFieldIdPrefix }}-active">
                            <input id="{{ $createExerciseFieldIdPrefix }}-active" type="checkbox" wire:model.live="createData.is_active" />
                            <span class="exercise-toggle-track" aria-hidden="true"></span>
                            <span
                                class="exercise-toggle-label"
                                x-text="!!$wire.createData.is_active ? 'Active' : 'Inactive'"
                            ></span>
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
                x-bind:disabled="{{ $createExerciseModalSubmitting }}"
                x-on:click="if (!{{ $createExerciseModalSubmitting }}) {{ $createExerciseDraftPrefix }}DraftCancel($wire)"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="{{ $createExerciseModalSubmitting }}">
                <x-loading.busy-button alpine-busy="{{ $createExerciseModalSubmitting }}" idle-label="Create exercise" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
