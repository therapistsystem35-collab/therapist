@php
    use App\Domains\Templates\Enums\TemplateLevel;
    use App\Domains\Templates\Enums\TemplateType;

    $C = \App\Filament\Admin\Pages\Templates::fieldConstraints();
@endphp

<div
    id="at-overlay"
    class="plan-modal__overlay"
    onclick="if(event.target===this)closeAddTemplate()"
    role="dialog"
    aria-modal="true"
    aria-labelledby="at-title"
    wire:ignore
>
    <div class="plan-modal__dialog plan-modal__dialog--narrow">

        <div class="plan-modal__header">
            <div>
                <h2 id="at-title" class="plan-modal__title">Create template</h2>
                <p class="plan-modal__subtitle">
                    Define ownership, type, and level for this form template.
                </p>
            </div>
            <button
                type="button"
                class="plan-modal__close"
                onclick="closeAddTemplate()"
                aria-label="Close"
            >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6 6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <form
            id="at-form"
            onsubmit="return adminTemplatesSubmitForm(event, this, 'createTemplate')"
            novalidate
        >
            <div class="plan-modal__section">
                <p class="plan-modal__section-title">Ownership</p>
                <div class="plan-modal__grid">

                    <div class="plan-modal__field plan-modal__field--full">
                        <span class="plan-modal__label">
                            <span>Assigned to <span class="plan-modal__required">*</span></span>
                        </span>
                        <div class="templates-page__radio-group" role="radiogroup" aria-label="Template owner">
                            <label class="templates-page__radio">
                                <input
                                    type="radio"
                                    name="owner_type"
                                    value="admin"
                                    wire:model.defer="createData.owner_type"
                                    data-validate="true"
                                    data-label="Assigned to"
                                    required
                                />
                                <span>Me (administrator)</span>
                            </label>
                            <label class="templates-page__radio">
                                <input
                                    type="radio"
                                    name="owner_type"
                                    value="therapist"
                                    wire:model.defer="createData.owner_type"
                                    data-validate="true"
                                    data-label="Assigned to"
                                    required
                                />
                                <span>Therapist</span>
                            </label>
                        </div>
                        <span class="plan-modal__error" data-client-error-for="at-owner-type" style="display:none"></span>
                        @error('createData.owner_type')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div
                        class="plan-modal__field plan-modal__field--full"
                        data-at-therapist-wrap
                        style="display: none;"
                    >
                        <label for="at-therapist" class="plan-modal__label">
                            <span>Therapist <span class="plan-modal__required">*</span></span>
                            <span class="plan-modal__hint">Active accounts only</span>
                        </label>
                        <select
                            id="at-therapist"
                            name="therapist_user_id"
                            class="plan-modal__input"
                            wire:model.defer="createData.therapist_user_id"
                            data-validate="true"
                            data-label="Therapist"
                        >
                            <option value="">Select an active therapist</option>
                            @foreach ($this->activeTherapists as $therapist)
                                <option value="{{ $therapist['user_id'] }}">{{ $therapist['label'] }}</option>
                            @endforeach
                        </select>
                        <span class="plan-modal__error" data-client-error-for="at-therapist" style="display:none"></span>
                        @error('createData.therapist_user_id')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="plan-modal__field plan-modal__field--full">
                        <label for="at-is-default" class="plan-modal__label">
                            <span>Platform default</span>
                            <span class="plan-modal__hint">Set from owner selection</span>
                        </label>
                        <input
                            id="at-is-default"
                            type="text"
                            class="plan-modal__input"
                            value="Yes (platform default)"
                            disabled
                            readonly
                        />
                    </div>
                </div>
            </div>

            <div class="plan-modal__section">
                <p class="plan-modal__section-title">Template details</p>
                <div class="plan-modal__grid">

                    <div class="plan-modal__field plan-modal__field--full">
                        <label for="at-name" class="plan-modal__label">
                            <span>Name <span class="plan-modal__required">*</span></span>
                            <span class="plan-modal__hint">{{ $C['name_min'] }}–{{ $C['name_max'] }} characters</span>
                        </label>
                        <input
                            id="at-name"
                            name="name"
                            type="text"
                            class="plan-modal__input"
                            wire:model.defer="createData.name"
                            placeholder="e.g. Initial assessment"
                            required
                            minlength="{{ $C['name_min'] }}"
                            maxlength="{{ $C['name_max'] }}"
                            data-validate="true"
                            data-label="Name"
                        />
                        <span class="plan-modal__error" data-client-error-for="at-name" style="display:none"></span>
                        @error('createData.name')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="plan-modal__field plan-modal__field--full">
                        <label for="at-desc" class="plan-modal__label">
                            <span>Description <span class="plan-modal__required">*</span></span>
                            <span class="plan-modal__hint">{{ $C['desc_min'] }}–{{ $C['desc_max'] }} characters</span>
                        </label>
                        <textarea
                            id="at-desc"
                            name="desc"
                            class="plan-modal__input"
                            wire:model.defer="createData.desc"
                            rows="4"
                            placeholder="Describe when therapists should use this template."
                            required
                            minlength="{{ $C['desc_min'] }}"
                            maxlength="{{ $C['desc_max'] }}"
                            data-validate="true"
                            data-label="Description"
                        ></textarea>
                        <span class="plan-modal__error" data-client-error-for="at-desc" style="display:none"></span>
                        @error('createData.desc')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="plan-modal__field">
                        <label for="at-type" class="plan-modal__label">
                            <span>Type <span class="plan-modal__required">*</span></span>
                        </label>
                        <select
                            id="at-type"
                            name="type"
                            class="plan-modal__input"
                            wire:model.defer="createData.type"
                            required
                            data-validate="true"
                            data-label="Type"
                        >
                            <option value="">Select type</option>
                            @foreach (TemplateType::cases() as $type)
                                <option value="{{ $type->value }}">{{ $type->label() }}</option>
                            @endforeach
                        </select>
                        <span class="plan-modal__error" data-client-error-for="at-type" style="display:none"></span>
                        @error('createData.type')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="plan-modal__field">
                        <label for="at-level" class="plan-modal__label">
                            <span>Level <span class="plan-modal__required">*</span></span>
                        </label>
                        <select
                            id="at-level"
                            name="level"
                            class="plan-modal__input"
                            wire:model.defer="createData.level"
                            required
                            data-validate="true"
                            data-label="Level"
                        >
                            <option value="">Select level</option>
                            @foreach (TemplateLevel::cases() as $level)
                                <option value="{{ $level->value }}">{{ $level->label() }}</option>
                            @endforeach
                        </select>
                        <span class="plan-modal__error" data-client-error-for="at-level" style="display:none"></span>
                        @error('createData.level')
                            <span class="plan-modal__error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="plan-modal__footer">
                <button
                    type="button"
                    class="plan-modal__btn plan-modal__btn--ghost"
                    onclick="closeAddTemplate()"
                >
                    Cancel
                </button>
                <button
                    id="at-submit"
                    type="submit"
                    class="plan-modal__btn plan-modal__btn--primary"
                >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    <span data-submit-label>Create template</span>
                    <span data-submit-loading hidden>Creating…</span>
                </button>
            </div>
        </form>
    </div>
</div>
