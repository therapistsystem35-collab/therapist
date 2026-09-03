<x-form-modal
    title="Clinic location"
    subtitle="{{ $appointmentRemindersEnabled
        ? 'These details power the clinic reminder\'s location and phone variables.'
        : 'These details are used for clinic appointments.' }}"
    alpine-show="locationFormModalOpen"
    alpine-close-method="closeLocationForm"
    lock-when="locationFormSubmitting"
    wire-reset-method="resetLocationForm"
    dialog-id="physio-location-form"
    modal-class="appt-location-modal tm-modal--case"
>
    <form
        wire:ignore.self
        x-on:submit.prevent="submitLocationForm($el)"
    >
        <fieldset class="tm-form-body" x-bind:disabled="locationFormSubmitting">
            @include('filament.physio.pages.partials.location-form-fields-alpine')
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="locationFormSubmitting"
                x-on:click="closeLocationForm()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="locationFormSubmitting"
            >
                <span
                    class="tl-loading-busy"
                    x-bind:aria-busy="locationFormSubmitting ? 'true' : 'false'"
                >
                    <span
                        class="tl-loading-spinner tl-loading-spinner--btn"
                        x-show="locationFormSubmitting"
                        x-cloak
                        aria-hidden="true"
                    ></span>
                    <span x-show="! locationFormSubmitting" x-text="editingLocationIdLocal ? 'Save location' : 'Add location'"></span>
                    <span x-show="locationFormSubmitting" x-cloak>Saving…</span>
                </span>
            </button>
        </div>
    </form>
</x-form-modal>
