{{-- Pattern A typed delete — always rendered. --}}
<div
    x-data="{
        confirmText: '',
        deleteCaseSubmitting: false,
    }"
    x-on:close-delete-case-modal.window="confirmText = ''; deleteCaseSubmitting = false"
    x-effect="if (! $wire.showDeleteCaseModal) { confirmText = ''; deleteCaseSubmitting = false }"
>
    <x-confirm-modal
        title="Delete Case"
        subtitle="This action cannot be undone"
        alpine-show="$wire.showDeleteCaseModal"
        alpine-close-method="$wire.closeDeleteCaseModal()"
        lock-when="deleteCaseSubmitting"
        dialog-id="delete-case"
        variant="alert"
    >
        <p class="tm-confirm-text">
            This will permanently delete the case and all its sessions,
            exercises, assessments, and documents.
            Type <strong class="tm-required">DELETE</strong> to confirm.
        </p>

        <div class="tm-field" style="margin-top: 0.75rem;">
            <label for="delete-case-confirm-input" class="tm-label">Confirmation</label>
            <input
                id="delete-case-confirm-input"
                type="text"
                x-model="confirmText"
                wire:model="deleteConfirmText"
                class="tm-input"
                placeholder="Type DELETE here"
                autocomplete="off"
                x-bind:disabled="deleteCaseSubmitting"
                style="font-family: ui-monospace, monospace; letter-spacing: 0.05em;"
            >
        </div>

        <x-slot:footer>
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="deleteCaseSubmitting"
                x-on:click="!deleteCaseSubmitting && $wire.closeDeleteCaseModal()"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--danger"
                x-bind:disabled="deleteCaseSubmitting || confirmText !== 'DELETE'"
                x-on:click="
                    if (deleteCaseSubmitting || confirmText !== 'DELETE') return;
                    deleteCaseSubmitting = true;
                    $wire.deleteCase().finally(() => { deleteCaseSubmitting = false; });
                "
            >
                <x-loading.busy-button
                    alpine-busy="deleteCaseSubmitting"
                    idle-label="Delete Case"
                    busy-label="Deleting…"
                />
            </button>
        </x-slot:footer>
    </x-confirm-modal>
</div>
