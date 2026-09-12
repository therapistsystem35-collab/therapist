@php
    use App\Domains\Templates\Enums\TemplateFieldType;
    use App\Domains\Templates\Enums\TemplateType;

    $C = \App\Filament\Admin\Pages\Templates::fieldConstraints();
@endphp

<x-form-modal
    title="Create template"
    subtitle="Define ownership, type, and where this form template applies."
    alpine-show="createModalOpen"
    wire-reset-method="resetCreateForm"
    lock-when="templateCreateSubmitting"
    dialog-id="create-template-modal"
>
    <form x-on:submit.prevent="submitCreateTemplate($el)">
        <fieldset class="tm-form-body" x-bind:disabled="templateCreateSubmitting">
            <section class="tm-section">
                <h3 class="tm-section__title">Ownership</h3>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <span class="tm-label">Assigned to <span class="tm-required">*</span></span>
                        <div class="templates-page__radio-group" role="radiogroup" aria-label="Template owner">
                            <label class="templates-page__radio">
                                <input
                                    type="radio"
                                    name="owner_type"
                                    value="admin"
                                    wire:model.live="createData.owner_type"
                                    required
                                />
                                <span>Me (administrator)</span>
                            </label>
                            <label class="templates-page__radio">
                                <input
                                    type="radio"
                                    name="owner_type"
                                    value="therapist"
                                    wire:model.live="createData.owner_type"
                                    required
                                />
                                <span>Therapist</span>
                            </label>
                        </div>
                        @error('createData.owner_type')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full" x-show="isTherapistOwner()">
                        <label for="at-therapist" class="tm-label">
                            Therapist <span class="tm-required">*</span>
                            <span class="tm-hint">Active accounts only</span>
                        </label>
                        <select
                            id="at-therapist"
                            name="therapist_user_id"
                            class="tm-input @error('createData.therapist_user_id') is-invalid @enderror"
                            wire:model.blur="createData.therapist_user_id"
                            x-bind:required="isTherapistOwner()"
                        >
                            <option value="">Select an active therapist</option>
                            @foreach ($this->activeTherapists as $therapist)
                                <option value="{{ $therapist['user_id'] }}">{{ $therapist['label'] }}</option>
                            @endforeach
                        </select>
                        @error('createData.therapist_user_id')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="at-is-default" class="tm-label">
                            Platform default
                            <span class="tm-hint">Set from owner selection</span>
                        </label>
                        <input
                            id="at-is-default"
                            type="text"
                            class="tm-input"
                            x-bind:value="isTherapistOwner() ? 'No (therapist-owned)' : 'Yes (platform default)'"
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
                        <label for="at-name" class="tm-label">
                            Name <span class="tm-required">*</span>
                            <span class="tm-hint">{{ $C['name_min'] }}-{{ $C['name_max'] }} characters</span>
                        </label>
                        <input
                            id="at-name"
                            name="name"
                            type="text"
                            class="tm-input @error('createData.name') is-invalid @enderror"
                            wire:model.blur="createData.name"
                            placeholder="e.g. Initial assessment"
                            required
                            minlength="{{ $C['name_min'] }}"
                            maxlength="{{ $C['name_max'] }}"
                            x-name-capitalize
                        />
                        @error('createData.name')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="at-desc" class="tm-label">
                            Description <span class="tm-required">*</span>
                            <span class="tm-hint">{{ $C['desc_min'] }}-{{ $C['desc_max'] }} characters</span>
                        </label>
                        <textarea
                            id="at-desc"
                            name="desc"
                            class="tm-input @error('createData.desc') is-invalid @enderror"
                            wire:model.blur="createData.desc"
                            rows="4"
                            placeholder="Describe when therapists should use this template."
                            required
                            minlength="{{ $C['desc_min'] }}"
                            maxlength="{{ $C['desc_max'] }}"
                        ></textarea>
                        @error('createData.desc')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="at-type" class="tm-label">
                            Type <span class="tm-required">*</span>
                        </label>
                        <select
                            id="at-type"
                            name="type"
                            class="tm-input @error('createData.type') is-invalid @enderror"
                            wire:model.blur="createData.type"
                            required
                        >
                            <option value="">Select type</option>
                            @foreach (TemplateType::cases() as $type)
                                <option value="{{ $type->value }}">{{ $type->label() }}</option>
                            @endforeach
                        </select>
                        @error('createData.type')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <span class="tm-label">
                            Applies to <span class="tm-required">*</span>
                        </span>
                        <div class="tm-applies-toggle-group" aria-label="Applies to">
                            <label class="tm-applies-toggle">
                                <input type="checkbox" wire:model.live="createData.applies_to_case">
                                <svg class="tm-applies-toggle__icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.25 7.312a1 1 0 0 1-1.42 0L3.29 9.224a1 1 0 1 1 1.42-1.408l4.04 4.073 6.54-6.593a1 1 0 0 1 1.414-.006Z" clip-rule="evenodd" />
                                </svg>
                                <span>Case</span>
                            </label>
                            <label class="tm-applies-toggle">
                                <input type="checkbox" wire:model.live="createData.applies_to_session">
                                <svg class="tm-applies-toggle__icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.25 7.312a1 1 0 0 1-1.42 0L3.29 9.224a1 1 0 1 1 1.42-1.408l4.04 4.073 6.54-6.593a1 1 0 0 1 1.414-.006Z" clip-rule="evenodd" />
                                </svg>
                                <span>Session</span>
                            </label>
                        </div>
                        @error('createData.applies_to_case')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </section>

            <section class="tm-section">
                <h3 class="tm-section__title">Fields</h3>
                <p class="tm-hint tm-hint--section">Optional — leave empty to create a metadata-only template. Drag questions from the toolbox.</p>

                <script type="application/json" id="template-survey-designer-schema">@json($this->createDesignerSchema())</script>
                <script type="application/json" id="template-survey-designer-locked-ids">[]</script>
                <div class="tpl-designer tpl-designer--compact" wire:ignore>
                    <aside class="tpl-designer__toolbox" aria-label="Question types">
                        <p class="tpl-designer__toolbox-label">Add a question</p>
                        @foreach (TemplateFieldType::creatable() as $fieldType)
                            <button
                                type="button"
                                class="tpl-designer__tool"
                                data-toolbox-type="{{ $fieldType->value }}"
                                draggable="true"
                            >
                                {{ $fieldType->label() }}
                            </button>
                        @endforeach
                    </aside>
                    <div
                        id="template-survey-designer-canvas"
                        class="tpl-designer__canvas tpl-survey-preview"
                        aria-label="Form canvas"
                    ></div>
                    <aside
                        id="template-survey-designer-props"
                        class="tpl-designer__props"
                        aria-label="Question settings"
                    ></aside>
                </div>
            </section>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="templateCreateSubmitting"
                x-on:click="closeCreateTemplateModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="templateCreateSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="templateCreateSubmitting"
                    idle-label="Create template"
                    busy-label="Creating…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
