@php
    use App\Domains\Templates\Enums\TemplateType;

    $C = \App\Filament\Admin\Pages\Templates::fieldConstraints();
@endphp

<x-form-modal
    title="Edit template"
    subtitle="Update ownership, type, and where this form template applies."
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditTemplateModal"
    lock-when="templateEditSubmitting"
    dialog-id="edit-template-modal"
>
    <form wire:ignore.self x-on:submit.prevent="submitEditTemplate($el)">
        <fieldset class="tm-form-body" x-bind:disabled="templateEditSubmitting">
            <section class="tm-section">
                <h3 class="tm-section__title">Ownership</h3>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <span class="tm-label">Assigned to <span class="tm-required">*</span></span>
                        <div class="templates-page__radio-group" role="radiogroup" aria-label="Template owner">
                            <label class="templates-page__radio">
                                <input type="radio" name="edit_owner_type" value="admin" x-model="editTemplateDraft.owner_type" required />
                                <span>Me (administrator)</span>
                            </label>
                            <label class="templates-page__radio">
                                <input type="radio" name="edit_owner_type" value="therapist" x-model="editTemplateDraft.owner_type" required />
                                <span>Therapist</span>
                            </label>
                        </div>
                        @error('editData.owner_type')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full" x-show="isEditTherapistOwner()">
                        <label for="et-therapist" class="tm-label">
                            Therapist <span class="tm-required">*</span>
                            <span class="tm-hint">Active accounts only</span>
                        </label>
                        <select
                            id="et-therapist"
                            name="edit_therapist_user_id"
                            class="tm-input @error('editData.therapist_user_id') is-invalid @enderror"
                            x-model="editTemplateDraft.therapist_user_id"
                            x-bind:required="isEditTherapistOwner()"
                        >
                            <option value="">Select an active therapist</option>
                            @foreach ($this->activeTherapists as $therapist)
                                <option value="{{ $therapist['user_id'] }}">{{ $therapist['label'] }}</option>
                            @endforeach
                        </select>
                        @error('editData.therapist_user_id')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="et-is-default" class="tm-label">
                            Platform default
                            <span class="tm-hint">Set from owner selection</span>
                        </label>
                        <input
                            id="et-is-default"
                            type="text"
                            class="tm-input"
                            x-bind:value="isEditTherapistOwner() ? 'No (therapist-owned)' : 'Yes (platform default)'"
                            disabled
                            readonly
                        />
                    </div>
                </div>
            </section>

            <section class="tm-section">
                <h3 class="tm-section__title">Template details</h3>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="et-name" class="tm-label">
                            Name <span class="tm-required">*</span>
                            <span class="tm-hint">{{ $C['name_min'] }}-{{ $C['name_max'] }} characters</span>
                        </label>
                        <input
                            id="et-name"
                            name="edit_name"
                            type="text"
                            class="tm-input @error('editData.name') is-invalid @enderror"
                            x-model="editTemplateDraft.name"
                            placeholder="e.g. Initial assessment"
                            required
                            minlength="{{ $C['name_min'] }}"
                            maxlength="{{ $C['name_max'] }}"
                            x-name-capitalize
                        />
                        @error('editData.name')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="et-desc" class="tm-label">
                            Description <span class="tm-required">*</span>
                            <span class="tm-hint">{{ $C['desc_min'] }}-{{ $C['desc_max'] }} characters</span>
                        </label>
                        <textarea
                            id="et-desc"
                            name="edit_desc"
                            class="tm-input @error('editData.desc') is-invalid @enderror"
                            x-model="editTemplateDraft.desc"
                            rows="4"
                            placeholder="Describe when therapists should use this template."
                            required
                            minlength="{{ $C['desc_min'] }}"
                            maxlength="{{ $C['desc_max'] }}"
                        ></textarea>
                        @error('editData.desc')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="et-type" class="tm-label">
                            Type <span class="tm-required">*</span>
                        </label>
                        <select
                            id="et-type"
                            name="edit_type"
                            class="tm-input @error('editData.type') is-invalid @enderror"
                            x-model="editTemplateDraft.type"
                            required
                        >
                            <option value="">Select type</option>
                            @foreach (TemplateType::cases() as $type)
                                <option value="{{ $type->value }}">{{ $type->label() }}</option>
                            @endforeach
                        </select>
                        @error('editData.type')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <span class="tm-label">
                            Applies to <span class="tm-required">*</span>
                        </span>
                        <div class="tm-applies-toggle-group" aria-label="Applies to">
                            <label class="tm-applies-toggle">
                                <input type="checkbox" x-model="editTemplateDraft.applies_to_case">
                                <svg class="tm-applies-toggle__icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.25 7.312a1 1 0 0 1-1.42 0L3.29 9.224a1 1 0 1 1 1.42-1.408l4.04 4.073 6.54-6.593a1 1 0 0 1 1.414-.006Z" clip-rule="evenodd" />
                                </svg>
                                <span>Case</span>
                            </label>
                            <label class="tm-applies-toggle">
                                <input type="checkbox" x-model="editTemplateDraft.applies_to_session">
                                <svg class="tm-applies-toggle__icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.25 7.312a1 1 0 0 1-1.42 0L3.29 9.224a1 1 0 1 1 1.42-1.408l4.04 4.073 6.54-6.593a1 1 0 0 1 1.414-.006Z" clip-rule="evenodd" />
                                </svg>
                                <span>Session</span>
                            </label>
                        </div>
                        @error('editData.applies_to_case')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </section>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="templateEditSubmitting"
                x-on:click="closeEditTemplateModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="templateEditSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="templateEditSubmitting"
                    idle-label="Save changes"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
