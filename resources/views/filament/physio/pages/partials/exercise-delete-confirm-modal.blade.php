<x-confirm-modal
    title="Delete exercise?"
    subtitle="This action cannot be undone."
    alpine-show="deleteModalOpen"
    lock-when="deleteSubmitting"
    dialog-id="physio-delete-exercise-modal"
>
    <p class="tm-confirm-text">
        Permanently remove
        <strong class="tm-confirm-name" x-text="exercises[0] ? exercises[0].name : 'this exercise'"></strong>
        from your library?
    </p>
    <p class="tm-confirm-hint">
        Deletion is only available when this exercise has not been used in any workout session.
    </p>

    <x-slot:footer>
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="deleteSubmitting"
            x-on:click="closeDeleteModalPatternA()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="deleteSubmitting"
            x-on:click="confirmDeleteExercisePatternA()"
        >
            <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete exercise" busy-label="Deleting…" />
        </button>
    </x-slot:footer>
</x-confirm-modal>

<x-confirm-modal
    title="Delete attachment?"
    subtitle="This action cannot be undone."
    alpine-show="deleteAttachmentModalOpen"
    lock-when="deleteAttachmentSubmitting"
    dialog-id="physio-delete-exercise-attachment-modal"
>
    <p class="tm-confirm-text">
        Permanently delete
        <strong class="tm-confirm-name" x-text="pendingDeleteAttachmentName || 'this attachment'"></strong>?
    </p>

    <x-slot:footer>
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="deleteAttachmentSubmitting"
            x-on:click="closeDeleteAttachmentModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="deleteAttachmentSubmitting"
            x-on:click="confirmDeleteAttachment()"
        >
            <x-loading.busy-button alpine-busy="deleteAttachmentSubmitting" idle-label="Delete attachment" busy-label="Deleting…" />
        </button>
    </x-slot:footer>
</x-confirm-modal>
