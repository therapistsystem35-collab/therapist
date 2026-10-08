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
            @include('filament.physio.pages.partials.exercise-form-fields', [
                'wirePrefix' => 'createData',
                'idPrefix' => $createExerciseFieldIdPrefix,
                'legacy' => [],
                'attachments' => [
                    'wireProperty' => 'createDocuments',
                    'idPrefix' => $createExerciseFieldIdPrefix,
                    'draftRestoredVar' => $createExerciseDraftRestoredVar,
                    'draftHadAttachmentsVar' => $createExerciseDraftHadAttachmentsVar,
                ],
            ])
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
