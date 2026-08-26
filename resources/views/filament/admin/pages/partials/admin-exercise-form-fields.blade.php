@php
    use App\Domains\Exercises\Support\ExerciseBodyAreas;
    use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
    use App\Domains\Exercises\Support\ExerciseTargetMuscles;

    /** @var string $wirePrefix createData|editData */
    /** @var string $idPrefix */
    /** @var 'create'|'edit' $mode */
  /** @var array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>} $filterOptions */
    /** @var list<array{user_id: int, label: string}> $createrTherapists */
    /** @var array<string, int|string> $limits */

    $notSpecified = (string) ($limits['notSpecified'] ?? 'Not specified');
    $nameMax = (int) ($limits['nameMax'] ?? 120);
    $descMax = (int) ($limits['descMax'] ?? 1000);
    $instructionsMax = (int) ($limits['instructionsMax'] ?? 4000);
    $equipmentMax = (int) ($limits['equipmentMax'] ?? 150);
    $videoUrlMax = (int) ($limits['videoUrlMax'] ?? 2048);

    $bodyAreas = $filterOptions['body_areas'] ?? [];
    $difficulties = $filterOptions['difficulties'] ?? [];
    $targetMuscles = $filterOptions['target_muscles'] ?? [];

    $createrField = "{$wirePrefix}.creater_type";
    $showOtherCreater = $mode === 'edit';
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

<div class="tm-section">
    <p class="tm-section__title">Creater / owner</p>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <span class="tm-label">Who created this exercise?</span>
            <div class="exercises-page__modal-radio-stack">
                <label class="exercises-page__modal-radio">
                    <input
                        type="radio"
                        name="{{ $idPrefix }}_creater_type"
                        value="me"
                        wire:model.live="{{ $createrField }}"
                        x-on:change="if ($event.target.checked) { $wire.set('{{ $wirePrefix }}.is_default', true); }"
                    />
                    <span class="exercises-page__modal-radio-text">Me</span>
                    <span class="exercises-page__modal-radio-hint">Uses your logged-in user</span>
                </label>
                <label class="exercises-page__modal-radio">
                    <input
                        type="radio"
                        name="{{ $idPrefix }}_creater_type"
                        value="therapist"
                        wire:model.live="{{ $createrField }}"
                        x-on:change="if ($event.target.checked) { $wire.set('{{ $wirePrefix }}.is_default', false); }"
                    />
                    <span class="exercises-page__modal-radio-text">Therapist</span>
                    <span class="exercises-page__modal-radio-hint">Pick a therapist account</span>
                </label>
                @if ($showOtherCreater)
                    <label
                        class="exercises-page__modal-radio"
                        x-show="$wire.{{ $wirePrefix }}.creater_other_label"
                        x-cloak
                    >
                        <input
                            type="radio"
                            name="{{ $idPrefix }}_creater_type"
                            value="other"
                            wire:model.live="{{ $createrField }}"
                        />
                        <span class="exercises-page__modal-radio-text">Keep current link</span>
                        <span class="exercises-page__modal-radio-hint" x-text="$wire.{{ $wirePrefix }}.creater_other_label"></span>
                    </label>
                @endif
            </div>
            @error("{$wirePrefix}.creater_type")
                <span class="tm-error">{{ $message }}</span>
            @enderror
            @error("{$wirePrefix}.creater_me_user_id")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>

        <div
            class="tm-field tm-field--full"
            x-show="$wire.{{ $wirePrefix }}.creater_type === 'therapist'"
            x-cloak
        >
            <label for="{{ $idPrefix }}-creater-therapist" class="tm-label">Therapist</label>
            <select
                id="{{ $idPrefix }}-creater-therapist"
                name="creater_therapist_user_id"
                class="tm-input @error("{$wirePrefix}.creater_therapist_user_id") is-invalid @enderror"
                wire:model.blur="{{ $wirePrefix }}.creater_therapist_user_id"
                x-bind:required="$wire.{{ $wirePrefix }}.creater_type === 'therapist'"
            >
                <option value="">Select a therapist…</option>
                @foreach ($createrTherapists as $therapist)
                    <option value="{{ $therapist['user_id'] }}">{{ $therapist['label'] }}</option>
                @endforeach
            </select>
            @if ($createrTherapists === [])
                <p class="tm-hint" style="margin-top: 0.35rem;">No therapist accounts found. Add a therapist user first.</p>
            @endif
            @error("{$wirePrefix}.creater_therapist_user_id")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>

<div class="tm-section">
    <p class="tm-section__title">Visibility and library</p>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <div class="exercises-page__modal-check-row">
                <label class="exercises-page__modal-check">
                    <input
                        type="checkbox"
                        name="is_active"
                        wire:model.live="{{ $wirePrefix }}.is_active"
                    />
                    <span class="exercises-page__modal-check-text">Active</span>
                    <span class="exercises-page__modal-check-hint">Exercise is available for use when enabled.</span>
                </label>
                <div class="exercises-page__modal-auto-status" aria-live="polite">
                    <span class="exercises-page__modal-check-text">Default library</span>
                    <p
                        class="exercises-page__modal-auto-status-value"
                        x-bind:class="$wire.{{ $wirePrefix }}.is_default ? 'exercises-page__modal-auto-status-value--on' : 'exercises-page__modal-auto-status-value--off'"
                    >
                        <span class="exercises-page__modal-auto-status-dot" aria-hidden="true"></span>
                        <span x-show="$wire.{{ $wirePrefix }}.is_default" x-cloak>Yes</span>
                        <span x-show="! $wire.{{ $wirePrefix }}.is_default" x-cloak>No</span>
                    </p>
                    <span class="exercises-page__modal-check-hint">
                        Auto: on for you, off for therapist.
                    </span>
                </div>
            </div>
            @error("{$wirePrefix}.is_active")
                <span class="tm-error">{{ $message }}</span>
            @enderror
            @error("{$wirePrefix}.is_default")
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>
