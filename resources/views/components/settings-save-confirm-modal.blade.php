@props([
    'dialogId' => 'settings-save-confirm',
    'hint' => 'These values will be persisted. You can change them again at any time.',
])

<x-confirm-modal
    title="Save changes?"
    alpine-show="confirmModalOpen"
    lock-when="settingsSaveSubmitting"
    :dialog-id="$dialogId"
>
    <p class="tm-confirm-text">
        Apply changes to
        <strong class="tm-confirm-name" x-text="pendingSectionLabel || 'this section'"></strong>?
    </p>
    <p class="tm-confirm-hint">{{ $hint }}</p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="settingsSaveSubmitting"
            x-on:click="cancelSettingsSave()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="settingsSaveSubmitting"
            x-on:click="confirmSettingsSave()"
        >
            <span x-show="! settingsSaveSubmitting">Confirm save</span>
            <span x-show="settingsSaveSubmitting" x-cloak>Saving…</span>
        </button>
    </x-slot>
</x-confirm-modal>
