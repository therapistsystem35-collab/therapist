@php
    $createExerciseModalShow = $createExerciseModalShow ?? 'createModalOpen';
    $createExerciseModalSubmitting = $createExerciseModalSubmitting ?? 'createSubmitting';
    $createExerciseDraftPrefix = $createExerciseDraftPrefix ?? 'createExercise';
    $createExerciseDialogId = $createExerciseDialogId ?? 'create-physio-exercise';
    $createExerciseFieldIdPrefix = $createExerciseFieldIdPrefix ?? 'physio-exercise';
    $createExerciseDraftRestoredVar = $createExerciseDraftRestoredVar ?? 'createExerciseDraftRestored';
    $createExerciseDraftHadAttachmentsVar = $createExerciseDraftHadAttachmentsVar ?? 'createExerciseDraftHadAttachments';
    $createExerciseTeleport = $createExerciseTeleport ?? false;
@endphp
<x-form-modal
    title="Create exercise"
    subtitle="Create and organize exercises for your therapist library."
    alpine-show="{{ $createExerciseModalShow }}"
    alpine-close-method="{{ $createExerciseDraftPrefix }}DraftAccidentalClose($wire)"
    lock-when="{{ $createExerciseModalSubmitting }}"
    dialog-id="{{ $createExerciseDialogId }}"
    overlay-class="exercise-create-overlay"
    modal-class="exercise-create-modal"
    :teleport="$createExerciseTeleport"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if ({{ $createExerciseModalSubmitting }}) return;
            if (! $el.reportValidity()) return;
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
            @include('filament.physio.pages.partials.exercise-form-fields', [
                'wirePrefix' => 'createData',
                'idPrefix' => $createExerciseFieldIdPrefix,
                'legacy' => [],
            ])

            <div class="tm-section">
                <div class="tm-grid">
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
