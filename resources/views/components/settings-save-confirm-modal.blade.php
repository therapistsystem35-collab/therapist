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
    <p
        class="tm-confirm-hint"
        x-show="pendingSaveAction === 'saveTimezone' && upcomingScheduledCount > 0"
        x-cloak
    >
        You have <span x-text="upcomingScheduledCount"></span>
        upcoming appointment<span x-text="upcomingScheduledCount === 1 ? '' : 's'"></span>.
        They'll keep their original time zone — only new bookings will use the new setting.
    </p>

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
            <x-loading.busy-button
                alpine-busy="settingsSaveSubmitting"
                idle-label="Confirm save"
                busy-label="Saving…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
