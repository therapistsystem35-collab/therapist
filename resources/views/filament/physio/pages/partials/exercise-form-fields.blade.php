{{--
    The one physio exercise form field set: create (library and session), library edit and details edit.

    Expects, on the Livewire component, the catalog option helpers (ProvidesExerciseCatalogOptions)
    and a public array property named by $wirePrefix ('createData' or 'editData').

    @param string $wirePrefix  Livewire property holding the form state.
    @param string $idPrefix    DOM id prefix for the inputs: {idPrefix}-name, -desc, -target, -equipment,
                               -body, -difficulty, -instructions, -video-url, -active.
    @param array|null $attachments  Params for exercise-form-attachments; omit for no attachments field.
    @param array  $legacy      Stored off-catalog values of the record being edited, keyed by column
                               (see ExerciseFormRules::offCatalogChoices). Each is rendered as an extra,
                               preselected option so a save keeps it. Empty on create.
--}}
@php
    $legacy = $legacy ?? [];
    $state = data_get($this, $wirePrefix) ?? [];
@endphp
<div class="tm-section">
    <p class="tm-section__title">Exercise details</p>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-name" class="tm-label">Name <span class="tm-required">*</span></label>
            <input
                id="{{ $idPrefix }}-name"
                type="text"
                maxlength="255"
                required
                wire:model.blur="{{ $wirePrefix }}.name"
                class="tm-input @error($wirePrefix.'.name') is-invalid @enderror"
                placeholder="Exercise name"
                autocomplete="off"
                x-name-capitalize
            />
            @error($wirePrefix.'.name') <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-desc" class="tm-label">Description</label>
            <textarea
                id="{{ $idPrefix }}-desc"
                rows="3"
                maxlength="5000"
                wire:model.blur="{{ $wirePrefix }}.desc"
                class="tm-input @error($wirePrefix.'.desc') is-invalid @enderror"
                placeholder="Short description"
            ></textarea>
            @error($wirePrefix.'.desc') <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-target" class="tm-label">Target muscle</label>
            <select
                id="{{ $idPrefix }}-target"
                wire:model.blur="{{ $wirePrefix }}.target_munscle"
                class="tm-input @error($wirePrefix.'.target_munscle') is-invalid @enderror"
            >
                <option value="Not specified">Not specified</option>
                @foreach ($this->getTargetMuscleOptions() as $option)
                    <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                @endforeach
                @isset($legacy['target_munscle'])
                    <option value="{{ $legacy['target_munscle'] }}" @selected(($state['target_munscle'] ?? null) === $legacy['target_munscle'])>{{ $legacy['target_munscle'] }}</option>
                @endisset
            </select>
            @error($wirePrefix.'.target_munscle') <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-equipment" class="tm-label">Equipment</label>
            <input
                id="{{ $idPrefix }}-equipment"
                type="text"
                maxlength="255"
                wire:model.blur="{{ $wirePrefix }}.equipment_needed"
                class="tm-input @error($wirePrefix.'.equipment_needed') is-invalid @enderror"
                placeholder="e.g. Resistance band"
                autocomplete="off"
            />
            @error($wirePrefix.'.equipment_needed') <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-body" class="tm-label">Body area</label>
            <select
                id="{{ $idPrefix }}-body"
                wire:model.blur="{{ $wirePrefix }}.body_area"
                class="tm-input @error($wirePrefix.'.body_area') is-invalid @enderror"
            >
                <option value="Not specified">Not specified</option>
                @foreach ($this->getBodyAreaOptions() as $option)
                    <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                @endforeach
                @isset($legacy['body_area'])
                    <option value="{{ $legacy['body_area'] }}" @selected(($state['body_area'] ?? null) === $legacy['body_area'])>{{ $legacy['body_area'] }}</option>
                @endisset
            </select>
            @error($wirePrefix.'.body_area') <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-difficulty" class="tm-label">Difficulty</label>
            <select
                id="{{ $idPrefix }}-difficulty"
                wire:model.blur="{{ $wirePrefix }}.difficulety_klevel"
                class="tm-input @error($wirePrefix.'.difficulety_klevel') is-invalid @enderror"
            >
                <option value="Not specified">Not specified</option>
                @foreach ($this->getDifficultyLevelOptions() as $option)
                    <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                @endforeach
                @isset($legacy['difficulety_klevel'])
                    <option value="{{ $legacy['difficulety_klevel'] }}" @selected(($state['difficulety_klevel'] ?? null) === $legacy['difficulety_klevel'])>{{ $legacy['difficulety_klevel'] }}</option>
                @endisset
            </select>
            @error($wirePrefix.'.difficulety_klevel') <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-instructions" class="tm-label">Instructions</label>
            <textarea
                id="{{ $idPrefix }}-instructions"
                rows="5"
                maxlength="65000"
                wire:model.blur="{{ $wirePrefix }}.instructions"
                class="tm-input @error($wirePrefix.'.instructions') is-invalid @enderror"
                placeholder="Therapist instructions"
            ></textarea>
            @error($wirePrefix.'.instructions') <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-video-url" class="tm-label">Video URL</label>
            <input
                id="{{ $idPrefix }}-video-url"
                type="url"
                maxlength="2048"
                wire:model.blur="{{ $wirePrefix }}.video_url"
                class="tm-input @error($wirePrefix.'.video_url') is-invalid @enderror"
                placeholder="https://…"
            />
            @error($wirePrefix.'.video_url') <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        @isset($attachments)
            @include('filament.physio.pages.partials.exercise-form-attachments', $attachments)
        @endisset

        <div class="tm-field tm-field--full">
            <label class="tm-label" for="{{ $idPrefix }}-active">Status</label>
            <label class="exercise-toggle" for="{{ $idPrefix }}-active">
                <input id="{{ $idPrefix }}-active" type="checkbox" wire:model.live="{{ $wirePrefix }}.is_active" />
                <span class="exercise-toggle-track" aria-hidden="true"></span>
                <span
                    class="exercise-toggle-label"
                    x-text="!!$wire.{{ $wirePrefix }}.is_active ? 'Active' : 'Inactive'"
                ></span>
            </label>
            @error($wirePrefix.'.is_active') <span class="tm-error">{{ $message }}</span> @enderror
        </div>
    </div>
</div>
