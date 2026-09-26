@php
    use App\Domains\Exercises\Support\ExerciseBodyAreas;
    use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
    use App\Domains\Exercises\Support\ExerciseTargetMuscles;
@endphp

<div class="tm-section">
    <p class="tm-section__title">Exercise details</p>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-name" class="tm-label">
                Name <span class="tm-required">*</span>
                <span class="tm-hint">Required · max {{ $nameMax }} characters</span>
            </label>
            <input
                id="{{ $idPrefix }}-name"
                name="name"
                type="text"
                class="tm-input @error("{$wirePrefix}.name") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.name"
                required
                minlength="1"
                maxlength="{{ $nameMax }}"
                autocomplete="off"
                x-name-capitalize
            />
            @error("{$wirePrefix}.name")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-desc" class="tm-label">
                Description
                <span class="tm-hint">Optional · max {{ $descMax }} characters</span>
            </label>
            <textarea
                id="{{ $idPrefix }}-desc"
                name="desc"
                class="tm-input tm-input--textarea @error("{$wirePrefix}.desc") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.desc"
                rows="3"
                maxlength="{{ $descMax }}"
            ></textarea>
            @error("{$wirePrefix}.desc")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-instructions" class="tm-label">
                Instructions
                <span class="tm-hint">Optional · max {{ $instructionsMax }} characters</span>
            </label>
            <textarea
                id="{{ $idPrefix }}-instructions"
                name="instructions"
                class="tm-input tm-input--textarea @error("{$wirePrefix}.instructions") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.instructions"
                rows="4"
                maxlength="{{ $instructionsMax }}"
            ></textarea>
            @error("{$wirePrefix}.instructions")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-video-url" class="tm-label">Video URL <span class="tm-hint">Optional</span></label>
            <input
                id="{{ $idPrefix }}-video-url"
                name="video_url"
                type="url"
                maxlength="{{ $videoUrlMax }}"
                class="tm-input @error("{$wirePrefix}.video_url") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.video_url"
                placeholder="https://…"
            />
            @error("{$wirePrefix}.video_url") <span class="tm-error">{{ $message }}</span> @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-target-muscle" class="tm-label">Target muscle</label>
            <select
                id="{{ $idPrefix }}-target-muscle"
                name="target_munscle"
                class="tm-input @error("{$wirePrefix}.target_munscle") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.target_munscle"
            >
                <option value="{{ $notSpecified }}">Not specified</option>
                @foreach ($targetMuscles as $opt)
                    <option value="{{ $opt }}">{{ ExerciseTargetMuscles::label($opt) }}</option>
                @endforeach
            </select>
            @error("{$wirePrefix}.target_munscle")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-body-area" class="tm-label">Body area</label>
            <select
                id="{{ $idPrefix }}-body-area"
                name="body_area"
                class="tm-input @error("{$wirePrefix}.body_area") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.body_area"
            >
                <option value="{{ $notSpecified }}">Not specified</option>
                @foreach ($bodyAreas as $opt)
                    <option value="{{ $opt }}">{{ ExerciseBodyAreas::label($opt) }}</option>
                @endforeach
            </select>
            @error("{$wirePrefix}.body_area")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field">
            <label for="{{ $idPrefix }}-difficulty" class="tm-label">Difficulty level</label>
            <select
                id="{{ $idPrefix }}-difficulty"
                name="difficulety_klevel"
                class="tm-input @error("{$wirePrefix}.difficulety_klevel") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.difficulety_klevel"
            >
                <option value="{{ $notSpecified }}">Not specified</option>
                @foreach ($difficulties as $opt)
                    <option value="{{ $opt }}">{{ ExerciseDifficultyLevels::label($opt) }}</option>
                @endforeach
            </select>
            @error("{$wirePrefix}.difficulety_klevel")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="tm-field tm-field--full">
            <label for="{{ $idPrefix }}-equipment" class="tm-label">
                Equipment needed
                <span class="tm-hint">Optional · max {{ $equipmentMax }} characters</span>
            </label>
            <input
                id="{{ $idPrefix }}-equipment"
                name="equipment_needed"
                type="text"
                class="tm-input @error("{$wirePrefix}.equipment_needed") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.equipment_needed"
                maxlength="{{ $equipmentMax }}"
                autocomplete="off"
            />
            @error("{$wirePrefix}.equipment_needed")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>

