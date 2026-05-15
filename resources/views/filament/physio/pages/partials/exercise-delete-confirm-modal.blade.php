<div
    class="modal-backdrop exercise-delete-backdrop"
    x-cloak
    x-show="showDeleteModal"
    x-transition.opacity
    x-on:click.self="!savingDelete && closeDeleteModal()"
    x-on:keydown.escape.window="!savingDelete && closeDeleteModal()"
>
    <div
        class="exercise-modal exercise-delete-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="physio-exercise-delete-title"
        x-show="showDeleteModal"
        x-transition.scale.origin.top
        x-on:click.stop
        x-bind:aria-busy="savingDelete ? 'true' : 'false'"
    >
        <div class="exercise-delete-modal__loading" x-show="savingDelete" x-cloak role="status" aria-live="polite">
            <span class="exercise-delete-modal__loading-spinner" aria-hidden="true"></span>
            <span>Deleting exercise…</span>
        </div>

        <div class="modal-header">
            <div>
                <p class="modal-eyebrow">Exercise library</p>
                <h3 id="physio-exercise-delete-title">Delete exercise?</h3>
                <p>This action cannot be undone.</p>
            </div>
            <button type="button" class="icon-close-btn" x-bind:disabled="savingDelete" x-on:click="!savingDelete && closeDeleteModal()">×</button>
        </div>

        <div class="exercise-delete-modal__body">
            <p class="exercise-delete-modal__lead">
                Permanently remove
                <strong x-text="exercises[0] ? exercises[0].name : 'this exercise'"></strong>
                from your library?
            </p>
            <p class="exercise-delete-modal__hint">
                Deletion is only available when this exercise has not been used in any workout session.
            </p>
        </div>

        <div class="modal-actions">
            <button type="button" class="secondary-btn" x-bind:disabled="savingDelete" x-on:click="!savingDelete && closeDeleteModal()">
                Cancel
            </button>
            <button
                type="button"
                class="primary-btn exercise-delete-modal__confirm"
                x-bind:disabled="savingDelete"
                x-bind:aria-busy="savingDelete"
                x-on:click="confirmDeleteExercise()"
            >
                <span x-show="!savingDelete">Delete exercise</span>
                <span x-show="savingDelete" x-cloak>Deleting…</span>
            </button>
        </div>
    </div>
</div>
