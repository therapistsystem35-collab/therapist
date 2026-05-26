<x-form-modal
    title="Add subscription plan"
    subtitle="Configure pricing, limits, and availability for a new tier."
    alpine-show="createModalOpen"
    wire-reset-method="resetCreateForm"
    lock-when="planCreateSubmitting"
    dialog-id="add-subscription-plan"
>
    <form
        id="sp-create-form"
        x-on:submit.prevent="
            if (planCreateSubmitting) return;
            if (! $el.reportValidity()) return;
            planCreateSubmitting = true;
            $wire.createPlan().finally(() => { planCreateSubmitting = false });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="planCreateSubmitting">
            @include('filament.admin.pages.partials.subscription-plan-form-fields', [
                'wirePrefix' => 'createData',
                'idPrefix' => 'sp-create',
            ])
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="planCreateSubmitting"
                x-on:click="if (! planCreateSubmitting) { createModalOpen = false; $wire.resetCreateForm(); }"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="planCreateSubmitting"
            >
                <span x-show="! planCreateSubmitting">Create plan</span>
                <span x-show="planCreateSubmitting" x-cloak>Creating…</span>
            </button>
        </div>
    </form>
</x-form-modal>
