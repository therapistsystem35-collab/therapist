@php
    $planLabel = $editData['name'] !== '' ? $editData['name'] : 'this plan';
@endphp

<x-form-modal
    title="Edit subscription plan"
    :subtitle="'Update pricing, limits, and availability for '.$planLabel.'.'"
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    lock-when="planEditSubmitting"
    dialog-id="edit-subscription-plan"
>
    <form
        id="sp-edit-form"
        x-on:submit.prevent="
            if (planEditSubmitting) return;
            if (! $el.reportValidity()) return;
            planEditSubmitting = true;
            $wire.updatePlan().finally(() => { planEditSubmitting = false });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="planEditSubmitting">
            <input type="hidden" wire:model="editData.plan_id" />

            @include('filament.admin.pages.partials.subscription-plan-form-fields', [
                'wirePrefix' => 'editData',
                'idPrefix' => 'sp-edit',
            ])
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="planEditSubmitting"
                x-on:click="if (! planEditSubmitting) { editModalOpen = false; $wire.resetEditForm(); }"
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
