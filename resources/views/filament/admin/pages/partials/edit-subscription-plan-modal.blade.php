<x-form-modal
    title="Edit subscription plan"
    subtitle="Update pricing, limits, and availability."
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditPlanModal"
    lock-when="planEditSubmitting"
    dialog-id="edit-subscription-plan"
>
    <form
        id="sp-edit-form"
        wire:ignore.self
        x-on:submit.prevent="
            submitEditPlan($el)
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="planEditSubmitting">
            @include('filament.admin.pages.partials.subscription-plan-edit-form-fields-alpine', [
                'idPrefix' => 'sp-edit',
            ])
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="planEditSubmitting"
                x-on:click="closeEditPlanModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="planEditSubmitting"
            >
                <span x-show="! planEditSubmitting">Save changes</span>
                <span x-show="planEditSubmitting" x-cloak>Saving…</span>
            </button>
        </div>
    </form>
</x-form-modal>
