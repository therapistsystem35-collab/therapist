<x-form-modal
    title="Add lead"
    subtitle="Track a therapist you have spoken to or have a phone number for."
    alpine-show="createModalOpen"
    wire-reset-method="resetCreateForm"
    alpine-close-method="closeCreateLeadModal"
    lock-when="leadCreateSubmitting"
    dialog-id="create-lead-modal"
>
    <form x-on:submit.prevent="submitCreateLead($el)">
        <fieldset class="tm-form-body" x-bind:disabled="leadCreateSubmitting">
            @include('filament.admin.pages.partials.lead-form-fields')
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="leadCreateSubmitting"
                x-on:click="closeCreateLeadModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="leadCreateSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="leadCreateSubmitting"
                    idle-label="Add lead"
                    busy-label="Adding…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
