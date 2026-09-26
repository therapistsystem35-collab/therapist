<x-confirm-modal
    title="Export therapist data"
    subtitle="Generates a downloadable archive of this therapist's patients, cases, sessions, and documents."
    alpine-show="exportModalOpen"
    lock-when="exportSubmitting"
    dialog-id="export-therapist"
>
    <p class="tm-confirm-text">
        Start a full data export for <strong class="tm-confirm-name">{{ $therapistName }}</strong>?
    </p>
    <p class="tm-confirm-hint">
        This runs in the background and may take a few minutes for accounts with many
        patients. You'll get a notification when the download is ready, and the file
        expires automatically after 48 hours.
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="exportSubmitting"
            x-on:click="closeExportModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="exportSubmitting"
            x-on:click="confirmExportTherapist()"
        >
            <x-loading.busy-button
                alpine-busy="exportSubmitting"
                idle-label="Start export"
                busy-label="Starting…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
