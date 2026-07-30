@php
    use App\Domains\Templates\Enums\TemplateFieldType;

    $fillingEntry = $this->fillingEntry;
    $isCaseClosed = ($case->status ?? null) === 'closed';
@endphp

<x-form-modal
    title="{{ $fillingEntry?->template?->name ?? 'Fill template' }}"
    subtitle="Changes save automatically."
    dialog-id="fill-template"
    alpine-show="fillTemplateModalOpen"
    wire-reset-method="resetFillTemplateModal"
    alpine-close-method="fillTemplateModalOpen = false"
    modal-class="tm-modal--wide"
>
    @if ($fillingEntry !== null)
        <div class="tm-form-body">
            @foreach ($this->displayFieldsForEntry($fillingEntry) as $field)
                @php
                    $fieldId = (int) $field->id;
                    $fieldType = TemplateFieldType::tryFrom($field->type);
                    $options = $this->selectOptionsForField($field);
                    $scaleConfig = $this->scaleConfigForField($field);
                    $hasError = isset($fillFieldErrors[$fieldId]);
                @endphp

                @if ($fieldType === TemplateFieldType::Section)
                    <div class="at-fill-section" wire:key="fill-section-{{ $fieldId }}">
                        <h3 class="at-fill-section__title">{{ $field->label }}</h3>
                        <hr class="at-fill-section__rule">
                    </div>
                    @continue
                @endif

                <div class="tm-field tm-field--full" wire:key="fill-field-{{ $fieldId }}">
                    <label for="fill-field-{{ $fieldId }}" class="tm-label">
                        {{ $field->label }}
                        @if ($field->required)
                            <span class="tm-required">*</span>
                        @endif
                    </label>

                    @switch($field->type)
                        @case('textarea')
                            <textarea
                                id="fill-field-{{ $fieldId }}"
                                rows="4"
                                class="tm-input @if($hasError) is-invalid @endif"
                                wire:model.live.debounce.600ms="fillAnswers.{{ $fieldId }}"
                                @disabled($isCaseClosed)
                            ></textarea>
                            @break

                        @case('number')
                            <input
                                id="fill-field-{{ $fieldId }}"
                                type="number"
                                step="any"
                                class="tm-input @if($hasError) is-invalid @endif"
                                wire:model.live.debounce.600ms="fillAnswers.{{ $fieldId }}"
                                @disabled($isCaseClosed)
                            />
                            @break

                        @case('date')
                            <input
                                id="fill-field-{{ $fieldId }}"
                                type="date"
                                class="tm-input @if($hasError) is-invalid @endif"
                                wire:model.live.debounce.600ms="fillAnswers.{{ $fieldId }}"
                                @disabled($isCaseClosed)
                            />
                            @break

                        @case('select')
                            <select
                                id="fill-field-{{ $fieldId }}"
                                class="tm-input @if($hasError) is-invalid @endif"
                                wire:model.live="fillAnswers.{{ $fieldId }}"
                                @disabled($isCaseClosed)
                            >
                                @unless($field->required)
                                    <option value="">— Select —</option>
                                @endunless
                                @foreach ($options as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                            @break

                        @case('boolean')
                            <select
                                id="fill-field-{{ $fieldId }}"
                                class="tm-input @if($hasError) is-invalid @endif"
                                wire:model.live="fillAnswers.{{ $fieldId }}"
                                @disabled($isCaseClosed)
                            >
                                <option value="">— Select —</option>
                                <option value="1">Yes</option>
                                <option value="0">No</option>
                            </select>
                            @break

                        @case('multiselect')
                            <div class="at-checkbox-group @if($hasError) is-invalid @endif">
                                @foreach ($options as $option)
                                    <label class="at-checkbox-item">
                                        <input
                                            type="checkbox"
                                            value="{{ $option }}"
                                            wire:model.live="fillAnswers.{{ $fieldId }}"
                                            @disabled($isCaseClosed)
                                        >
                                        <span>{{ $option }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @break

                        @case('scale')
                            <div class="at-scale-row">
                                @for ($level = $scaleConfig['min']; $level <= $scaleConfig['max']; $level += $scaleConfig['step'])
                                    <button
                                        type="button"
                                        class="at-scale-btn @if((string) ($fillAnswers[$fieldId] ?? '') === (string) $level) is-selected @endif"
                                        wire:click="setFillAnswer({{ $fieldId }}, '{{ $level }}')"
                                        @disabled($isCaseClosed)
                                    >{{ $level }}</button>
                                @endfor
                            </div>
                            @break

                        @default
                            <input
                                id="fill-field-{{ $fieldId }}"
                                type="text"
                                class="tm-input @if($hasError) is-invalid @endif"
                                wire:model.live.debounce.600ms="fillAnswers.{{ $fieldId }}"
                                @disabled($isCaseClosed)
                            />
                    @endswitch

                    @if ($hasError)
                        <span class="tm-error at-fill-error">{{ $fillFieldErrors[$fieldId] }}</span>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="tm-form-footer">
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-on:click="fillTemplateModalOpen = false; $wire.resetFillTemplateModal()"
            >
                Done
            </button>
        </div>
    @endif
</x-form-modal>
