<x-form-modal
    title="Add discount"
    subtitle="Create a new discount offer for this subscription plan."
    alpine-show="discountCreateModalOpen"
    wire-reset-method="resetCreateDiscountForm"
    lock-when="discountCreateSubmitting"
    dialog-id="add-discount"
>
    <form
        id="disc-create-form"
        x-on:submit.prevent="
            if (discountCreateSubmitting) return;
            if (! $el.reportValidity()) return;
            discountCreateSubmitting = true;
            $wire.createDiscount().finally(() => { discountCreateSubmitting = false });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="discountCreateSubmitting">
            @include('filament.admin.pages.partials.discount-form-fields', [
                'wirePrefix' => 'createDiscountData',
                'idPrefix' => 'disc-create',
            ])
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="discountCreateSubmitting"
                x-on:click="if (! discountCreateSubmitting) { discountCreateModalOpen = false; $wire.resetCreateDiscountForm(); }"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="discountCreateSubmitting"
            >
                <x-loading.busy-button alpine-busy="discountCreateSubmitting" idle-label="Create discount" busy-label="Creating…" />
            </button>
        </div>
    </form>
</x-form-modal>
