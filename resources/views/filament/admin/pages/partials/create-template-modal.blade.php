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
                <p class="tm-hint tm-hint--section">Optional — leave empty to create a metadata-only template.</p>

                @foreach ($createData['fields'] as $index => $field)
                    <div class="tm-field-row" wire:key="admin-create-field-row-{{ $index }}">
                        <div class="tm-field-row__grid">
                            <div class="tm-field tm-field--full">
                                <label class="tm-label">Label</label>
                                <input
                                    type="text"
                                    class="tm-input @error('newTemplate_fields.'.$index.'.label') is-invalid @enderror"
                                    wire:model="createData.fields.{{ $index }}.label"
                                />
                                @error('newTemplate_fields.'.$index.'.label')
                                    <span class="tm-error">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="tm-field">
                                <label class="tm-label">Type</label>
                                <select
                                    class="tm-input"
                                    wire:model.live="createData.fields.{{ $index }}.type"
                                >
                                    @foreach (TemplateFieldType::creatable() as $fieldType)
                                        <option value="{{ $fieldType->value }}">{{ $fieldType->label() }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="tm-field-row__required">
                                @if (($field['type'] ?? '') !== TemplateFieldType::Section->value)
                                    <label class="tm-checkbox-label">
                                        <input type="checkbox" wire:model="createData.fields.{{ $index }}.required" />
                                        Required
                                    </label>
                                @endif
                            </div>

                            <button
                                type="button"
                                class="tm-field-row__remove"
                                wire:click="removeField({{ $index }})"
                                @if (count($createData['fields']) <= 1) disabled @endif
                                title="Remove field"
                            >✕</button>
                        </div>

                        @if (in_array($field['type'] ?? '', TemplateFieldType::optionBearingValues(), true))
                            <div class="tm-options">
                                <p class="tm-hint tm-hint--flush">Options</p>
                                @foreach ($field['options'] ?? [] as $optionIndex => $option)
                                    <div class="tm-options__row">
                                        <input
                                            type="text"
                                            class="tm-input"
                                            placeholder="Option value"
                                            wire:model="createData.fields.{{ $index }}.options.{{ $optionIndex }}"
                                        />
                                        <button
                                            type="button"
                                            class="tm-btn tm-btn--cancel tm-btn--compact"
                                            wire:click="removeFieldOption({{ $index }}, {{ $optionIndex }})"
                                        >Remove</button>
                                    </div>
                                @endforeach
                                <button
                                    type="button"
                                    class="tm-btn tm-btn--secondary"
                                    wire:click="addFieldOption({{ $index }})"
                                >+ Add option</button>
                                @error('newTemplate_fields.'.$index.'.options')
                                    <span class="tm-error">{{ $message }}</span>
                                @enderror
                            </div>
                        @endif

                        @if (TemplateFieldType::tryFrom($field['type'] ?? '')?->bearsScaleConfig())
                            <div class="tm-scale-grid">
                                <div class="tm-field">
                                    <label class="tm-label">Min</label>
                                    <input type="number" class="tm-input" wire:model="createData.fields.{{ $index }}.scale_min" />
                                </div>
                                <div class="tm-field">
                                    <label class="tm-label">Max</label>
                                    <input type="number" class="tm-input" wire:model="createData.fields.{{ $index }}.scale_max" />
                                </div>
                                <div class="tm-field">
                                    <label class="tm-label">Step</label>
                                    <input type="number" min="1" class="tm-input" wire:model="createData.fields.{{ $index }}.scale_step" />
                                </div>
                                @error('newTemplate_fields.'.$index.'.scale_max')
                                    <span class="tm-error">{{ $message }}</span>
                                @enderror
                                @error('newTemplate_fields.'.$index.'.scale_step')
                                    <span class="tm-error">{{ $message }}</span>
                                @enderror
                            </div>
                        @endif
                    </div>
                @endforeach

                <button type="button" class="tm-add-field-btn" wire:click="addField">
                    + Add field
                </button>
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
                <span x-show="! templateCreateSubmitting">Create template</span>
                <span x-show="templateCreateSubmitting" x-cloak>Creating…</span>
            </button>
        </div>
    </form>
</x-form-modal>
