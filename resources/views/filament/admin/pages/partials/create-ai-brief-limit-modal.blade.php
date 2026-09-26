<x-form-modal
    title="Add case brief access"
    subtitle="Choose a therapist and how many case brief requests they can use."
    alpine-show="createModalOpen"
    wire-reset-method="resetCreateForm"
    alpine-close-method="closeCreateModal"
    lock-when="createSubmitting"
    dialog-id="create-ai-brief-limit-modal"
>
    <form x-on:submit.prevent="submitCreate($el)">
        <fieldset class="tm-form-body" x-bind:disabled="createSubmitting">
            <section class="tm-section">
                <h3 class="tm-section__title">Access</h3>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="cbl-therapist" class="tm-label">
                            Therapist <span class="tm-required">*</span>
                        </label>
                        <select
                            id="cbl-therapist"
                            class="tm-input @error('createData.therapistId') is-invalid @enderror"
                            wire:model.blur="createData.therapistId"
                            required
                            {!! \App\Core\Support\FormFieldA11y::toHtml('createData.therapistId', $errors) !!}
                        >
                            <option value="">Select a therapist</option>
                            @foreach ($eligibleTherapists as $option)
                                <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                        <x-form-field-error field="therapistId" wire-key="createData.therapistId" />
                    </div>

                    <div class="tm-field">
                        <label for="cbl-limit" class="tm-label">
                            Request limit <span class="tm-required">*</span>
                        </label>
                        <input
                            id="cbl-limit"
                            type="number"
                            inputmode="numeric"
                            min="1"
                            max="{{ $maxLimit }}"
                            step="1"
                            class="tm-input @error('createData.requestLimit') is-invalid @enderror"
                            wire:model.blur="createData.requestLimit"
                            required
                            {!! \App\Core\Support\FormFieldA11y::toHtml('createData.requestLimit', $errors) !!}
                        >
                        <x-form-field-error field="requestLimit" wire-key="createData.requestLimit" />
                    </div>
                </div>
            </section>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="createSubmitting"
                x-on:click="closeCreateModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="createSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="createSubmitting"
                    idle-label="Add access"
                    busy-label="Adding…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
