@php
    use App\Domains\Templates\Enums\TemplateLevel;
    use App\Domains\Templates\Enums\TemplateType;

    $C = \App\Filament\Admin\Pages\Templates::fieldConstraints();
@endphp

<x-form-modal
    title="Edit template"
    subtitle="Update ownership, type, and level for this form template."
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
                        <label for="et-level" class="tm-label">
                            Level <span class="tm-required">*</span>
                        </label>
                        <select
                            id="et-level"
                            name="edit_level"
                            class="tm-input @error('editData.level') is-invalid @enderror"
                            x-model="editTemplateDraft.level"
                            required
                        >
                            <option value="">Select level</option>
                            @foreach (TemplateLevel::cases() as $level)
                                <option value="{{ $level->value }}">{{ $level->label() }}</option>
                            @endforeach
                        </select>
                        @error('editData.level')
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
                <span x-show="! templateEditSubmitting">Save changes</span>
                <span x-show="templateEditSubmitting" x-cloak>Saving…</span>
            </button>
        </div>
    </form>
</x-form-modal>
