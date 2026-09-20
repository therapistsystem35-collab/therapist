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

@include('filament.shared.exercises.clinical-form-fields')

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
                <p class="tm-hint mt-1.5">No therapist accounts found. Add a therapist user first.</p>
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
