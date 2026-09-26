@props([
    'dialogId' => 'settings-save-confirm',
    'hint' => 'These values will be persisted. You can change them again at any time.',
    /** Host x-data must define upcomingScheduledCount and completedOnZoneChangeCount (profile tab timezone save). */
    'timezoneHint' => false,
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
    @if ($timezoneHint)
    <p
        class="tm-confirm-hint"
        x-show="pendingSaveAction === 'saveTimezone' && upcomingScheduledCount > 0"
        x-cloak
    >
        You have <span x-text="upcomingScheduledCount"></span>
        upcoming appointment<span x-text="upcomingScheduledCount === 1 ? '' : 's'"></span>.
        Their times will not change. Reminders not yet sent will follow the new time zone.
    </p>
    <p
        class="tm-confirm-hint"
        x-show="pendingSaveAction === 'saveTimezone' && completedOnZoneChangeCount > 0"
        x-cloak
    >
        <span x-text="completedOnZoneChangeCount"></span>
        appointment<span x-text="completedOnZoneChangeCount === 1 ? '' : 's'"></span>
        will be marked completed, because
        <span x-text="completedOnZoneChangeCount === 1 ? 'it has' : 'they have'"></span>
        already ended in the new time zone.
    </p>
    @endif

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
