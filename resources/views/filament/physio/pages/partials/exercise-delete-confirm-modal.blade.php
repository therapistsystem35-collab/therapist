<x-confirm-modal
    title="Delete exercise?"
    subtitle="This action cannot be undone."
    alpine-show="deleteModalOpen"
    lock-when="deleteSubmitting"
    dialog-id="physio-delete-exercise-modal"
>
    <p class="exercise-delete-modal__lead">
        Permanently remove
        <strong x-text="exercises[0] ? exercises[0].name : 'this exercise'"></strong>
        from your library?
    </p>
    <p class="exercise-delete-modal__hint">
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
            <span x-show="! deleteSubmitting">Delete exercise</span>
            <span x-show="deleteSubmitting" x-cloak>Deleting…</span>
        </button>
    </x-slot:footer>
</x-confirm-modal>
