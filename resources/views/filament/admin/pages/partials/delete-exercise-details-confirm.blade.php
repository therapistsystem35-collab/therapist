<x-confirm-modal
    title="Delete exercise?"
    subtitle="This action cannot be undone."
    alpine-show="deleteModalOpen"
    lock-when="deleteConfirming"
    dialog-id="delete-exercise-details"
>
    <p class="tm-confirm-text">
        This will permanently remove
        <strong class="tm-confirm-name">{{ $exerciseName }}</strong>.
    </p>
    <p class="tm-confirm-hint">
        Deletion is only allowed when the exercise is not linked to any workout session.
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="deleteConfirming"
            x-on:click="deleteModalOpen = false"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="deleteConfirming"
            x-on:click="
                if (deleteConfirming) return;
                deleteConfirming = true;
                $wire.confirmDeleteExercise().finally(() => { deleteConfirming = false });
            "
        >
            <span x-show="! deleteConfirming">Delete exercise</span>
            <span x-show="deleteConfirming" x-cloak>Deleting…</span>
        </button>
    </x-slot>
</x-confirm-modal>
