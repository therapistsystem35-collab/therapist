@php
    $plan = $this->planForDisplay();
@endphp

<x-confirm-modal
    title="Delete subscription plan?"
    :subtitle="'Remove '.$plan->name.' permanently.'"
    alpine-show="deleteModalOpen"
    lock-when="deleteConfirming"
    dialog-id="delete-subscription-plan"
>
    <p class="tm-confirm-text">
        Are you sure you want to delete
        <strong class="tm-confirm-name">{{ $plan->name }}</strong>?
    </p>
    <p class="tm-confirm-hint">
        You can only delete a plan when no therapist subscriptions reference it.
        If deletion fails, refresh the page and try again.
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
            x-on:click="confirmDeletePlan()"
        >
            <x-loading.busy-button
                alpine-busy="deleteConfirming"
                idle-label="Delete plan"
                busy-label="Deleting…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
