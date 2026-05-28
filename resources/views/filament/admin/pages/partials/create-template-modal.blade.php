@php
    use App\Domains\Templates\Enums\TemplateLevel;
    use App\Domains\Templates\Enums\TemplateType;

    $C = \App\Filament\Admin\Pages\Templates::fieldConstraints();
@endphp

<x-form-modal
    title="Create template"
    subtitle="Define ownership, type, and level for this form template."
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
                        <label for="at-level" class="tm-label">
                            Level <span class="tm-required">*</span>
                        </label>
                        <select
                            id="at-level"
                            name="level"
                            class="tm-input @error('createData.level') is-invalid @enderror"
                            wire:model.blur="createData.level"
                            required
                        >
                            <option value="">Select level</option>
                            @foreach (TemplateLevel::cases() as $level)
                                <option value="{{ $level->value }}">{{ $level->label() }}</option>
                            @endforeach
                        </select>
                        @error('createData.level')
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
