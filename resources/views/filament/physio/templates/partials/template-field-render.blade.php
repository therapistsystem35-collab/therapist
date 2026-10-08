@php
    use App\Domains\Templates\Enums\TemplateFieldType;

    /** @var object $field */
    $fieldType = TemplateFieldType::tryFrom((string) ($field->type ?? ''));
    $inputId = 'tpl-field-'.($fieldId ?? $fieldKey ?? 'preview');
    $isFillMode = ($mode ?? 'preview') === 'fill';
    $isDisplayMode = ($mode ?? 'preview') === 'display';
    $showControls = $isFillMode || $isDisplayMode;
    $isPreviewMode = ! $showControls;
    $isDisabled = (bool) ($disabled ?? $isDisplayMode);
    $scaleConfig = $scaleConfig ?? ['min' => 0, 'max' => 10, 'step' => 1];
    $gridConfig = $gridConfig ?? ['rows' => [], 'columns' => [], 'input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null]];
    $options = $options ?? [];
    $fieldValue = $fieldValue ?? null;
    $stringValue = is_string($fieldValue) ? $fieldValue : '';
    $arrayValue = ($fieldType === TemplateFieldType::Multiselect && is_array($fieldValue))
        ? array_values(array_map(static fn ($item): string => (string) $item, $fieldValue))
        : [];
    $previewText = $stringValue !== '' ? $stringValue : 'No answer yet';
    $typeBadge = trim((string) ($typeBadge ?? ''));
@endphp

@if ($fieldType === TemplateFieldType::Section)
    <div @class(['tpl-fillout-section', $wrapperClass ?? null]) wire:key="{{ $wireKey ?? 'tpl-section-'.($fieldId ?? $fieldKey ?? $field->label) }}">
        <p class="tpl-fillout-section__eyebrow">Section</p>
        <h3 class="tpl-fillout-section__title">{{ $field->label }}</h3>
        <hr class="tpl-fillout-section__rule">
    </div>
@else
    <div @class(['tpl-fillout-field', $wrapperClass ?? null]) wire:key="{{ $wireKey ?? 'tpl-field-'.($fieldId ?? $fieldKey ?? $field->label) }}">
        <div class="tpl-fillout-label-row">
            <label for="{{ $inputId }}" class="tpl-fillout-label">
                {{ $field->label }}
                @if ($field->required ?? false)
                    <span class="tpl-fillout-required">*</span>
                @endif
            </label>
            @if ($typeBadge !== '')
                <span class="tpl-fillout-type-badge">{{ $typeBadge }}</span>
            @endif
            @if ($showDeleteAnswer ?? false)
                <button type="button" class="tpl-fillout-delete" x-on:click="openDeleteAnswer({{ (int) $fieldId }})">
                    Delete answer
                </button>
            @endif
        </div>

        @switch($fieldType)
            @case(TemplateFieldType::Textarea)
                @if ($showControls)
                    <textarea
                        id="{{ $inputId }}"
                        rows="4"
                        maxlength="{{ \App\Domains\Templates\Support\TemplateAnswerValidator::TEXTAREA_MAX_LENGTH }}"
                        class="tpl-fillout-input tpl-fillout-input--textarea @if(($hasError ?? false) && $isFillMode) is-invalid @endif"
                        @if ($isFillMode) wire:model.live.debounce.600ms="fillAnswers.{{ $fieldId }}" @endif
                        @disabled($isDisabled)
                    ></textarea>
                @else
                    <div class="tpl-fillout-preview tpl-fillout-preview--text">{{ $stringValue !== '' ? $stringValue : 'No answer yet' }}</div>
                @endif
                @break

            @case(TemplateFieldType::Number)
                @if ($showControls)
                    <input
                        id="{{ $inputId }}"
                        type="number"
                        step="any"
                        class="tpl-fillout-input @if(($hasError ?? false) && $isFillMode) is-invalid @endif"
                        @if ($isFillMode) wire:model.live.debounce.600ms="fillAnswers.{{ $fieldId }}" @endif
                        @disabled($isDisabled)
                    />
                @else
                    <div class="tpl-fillout-preview">{{ $previewText }}</div>
                @endif
                @break

            @case(TemplateFieldType::Date)
                @if ($showControls)
                    <input
                        id="{{ $inputId }}"
                        type="date"
                        class="tpl-fillout-input @if(($hasError ?? false) && $isFillMode) is-invalid @endif"
                        @if ($isFillMode) wire:model.live.debounce.600ms="fillAnswers.{{ $fieldId }}" @endif
                        @disabled($isDisabled)
                    />
                @else
                    <div class="tpl-fillout-preview">{{ $previewText }}</div>
                @endif
                @break

            @case(TemplateFieldType::Select)
                @if ($showControls)
                    <select
                        id="{{ $inputId }}"
                        class="tpl-fillout-input @if(($hasError ?? false) && $isFillMode) is-invalid @endif"
                        @if ($isFillMode) wire:model.live="fillAnswers.{{ $fieldId }}" @endif
                        @disabled($isDisabled)
                    >
                        @unless ($field->required ?? false)
                            <option value="">— Select —</option>
                        @endunless
                        @foreach ($options as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                @else
                    <div class="tpl-fillout-preview">{{ $previewText }}</div>
                @endif
                @break

            @case(TemplateFieldType::Boolean)
                @php
                    $previewBoolean = $stringValue === '1' ? 'Yes' : ($stringValue === '0' ? 'No' : 'No answer yet');
                @endphp
                @if ($showControls)
                    <div @class(['tpl-fillout-choice-group', 'is-invalid' => ($hasError ?? false) && $isFillMode])>
                        @if (! ($field->required ?? false))
                            <label @class(['tpl-fillout-choice', 'is-disabled' => $isDisabled])>
                                <input
                                    type="radio"
                                    name="tpl-boolean-{{ $inputId }}"
                                    value=""
                                    @if ($isFillMode) wire:model.live="fillAnswers.{{ $fieldId }}" @endif
                                    @disabled($isDisabled)
                                >
                                <span class="tpl-fillout-choice__label">Not answered</span>
                            </label>
                        @endif
                        <label @class(['tpl-fillout-choice', 'is-disabled' => $isDisabled])>
                            <input
                                type="radio"
                                name="tpl-boolean-{{ $inputId }}"
                                value="1"
                                @if ($isFillMode) wire:model.live="fillAnswers.{{ $fieldId }}" @endif
                                @disabled($isDisabled)
                            >
                            <span class="tpl-fillout-choice__label">Yes</span>
                        </label>
                        <label @class(['tpl-fillout-choice', 'is-disabled' => $isDisabled])>
                            <input
                                type="radio"
                                name="tpl-boolean-{{ $inputId }}"
                                value="0"
                                @if ($isFillMode) wire:model.live="fillAnswers.{{ $fieldId }}" @endif
                                @disabled($isDisabled)
                            >
                            <span class="tpl-fillout-choice__label">No</span>
                        </label>
                    </div>
                @else
                    <div class="tpl-fillout-preview">{{ $previewBoolean }}</div>
                @endif
                @break

            @case(TemplateFieldType::Multiselect)
                @if ($showControls)
                    <div @class(['tpl-fillout-choice-group', 'is-invalid' => ($hasError ?? false) && $isFillMode])>
                        @foreach ($options as $option)
                            <label @class(['tpl-fillout-choice', 'is-disabled' => $isDisabled])>
                                <input
                                    type="checkbox"
                                    value="{{ $option }}"
                                    @if ($isFillMode) wire:model.live="fillAnswers.{{ $fieldId }}" @endif
                                    @disabled($isDisabled)
                                >
                                <span class="tpl-fillout-choice__label">{{ $option }}</span>
                            </label>
                        @endforeach
                    </div>
                @else
                    @if ($arrayValue !== [])
                        <div class="tpl-fillout-pill-list">
                            @foreach ($arrayValue as $item)
                                <span class="tpl-fillout-pill">{{ $item }}</span>
                            @endforeach
                        </div>
                    @else
                        <div class="tpl-fillout-preview">No answer yet</div>
                    @endif
                @endif
                @break

            @case(TemplateFieldType::Scale)
                @php
                    $scaleMin = (int) ($scaleConfig['min'] ?? 0);
                    $scaleMax = (int) ($scaleConfig['max'] ?? 10);
                    $scaleStep = max(1, (int) ($scaleConfig['step'] ?? 1));
                    if ($scaleMax < $scaleMin) {
                        $scaleMax = $scaleMin;
                    }
                    $scaleLevels = [];
                    for ($level = $scaleMin; $level <= $scaleMax && count($scaleLevels) < 24; $level += $scaleStep) {
                        $scaleLevels[] = $level;
                    }
                @endphp
                <div class="tpl-fillout-scale-labels">
                    <span>{{ $scaleMin }}</span>
                    <span>{{ $scaleMax }}</span>
                </div>
                <div class="tpl-fillout-scale-grid">
                    @foreach ($scaleLevels as $level)
                        @if ($isFillMode)
                            <button
                                type="button"
                                class="tpl-fillout-scale-btn @if((string) ($selectedScale ?? '') === (string) $level) is-selected @endif"
                                wire:click="setFillAnswer({{ $fieldId }}, '{{ $level }}')"
                                @disabled($isDisabled)
                            >{{ $level }}</button>
                        @else
                            <button type="button" class="tpl-fillout-scale-btn @if((string) ($selectedScale ?? '') === (string) $level) is-selected @endif" disabled>{{ $level }}</button>
                        @endif
                    @endforeach
                </div>
                @if ($isPreviewMode && $stringValue === '')
                    <div class="tpl-fillout-preview tpl-fillout-preview--subtle">No answer yet</div>
                @endif
                @break

            @case(TemplateFieldType::Grid)
                @php
                    $gridValue = is_array($fieldValue) ? $fieldValue : [];
                    $gridSuffix = $gridConfig['input']['suffix'] ?? '';
                @endphp
                <div class="tpl-fillout-grid-wrap">
                    <table class="tpl-fillout-grid-table">
                        <thead>
                            <tr>
                                <th></th>
                                @foreach ($gridConfig['columns'] as $column)
                                    <th>{{ $column['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($gridConfig['rows'] as $row)
                                <tr>
                                    <td>{{ $row['label'] }}</td>
                                    @foreach ($gridConfig['columns'] as $column)
                                        @php
                                            $cellValue = (string) ($gridValue[$row['key']][$column['key']] ?? '');
                                        @endphp
                                        <td data-label="{{ $column['label'] }}">
                                            @if ($showControls)
                                                <input
                                                    type="number"
                                                    class="tpl-fillout-grid-input @if(($hasError ?? false) && $isFillMode) is-invalid @endif"
                                                    @if ($isFillMode) wire:model.live.debounce.600ms="fillAnswers.{{ $fieldId }}.{{ $row['key'] }}.{{ $column['key'] }}" @endif
                                                    value="{{ $isDisplayMode ? $cellValue : '' }}"
                                                    min="{{ $gridConfig['input']['min'] }}"
                                                    max="{{ $gridConfig['input']['max'] }}"
                                                    placeholder="{{ $gridSuffix }}"
                                                    @disabled($isDisabled)
                                                />
                                            @else
                                                <span class="{{ $cellValue === '' ? 'tpl-fillout-grid-empty' : '' }}">
                                                    {{ $cellValue === '' ? '—' : $cellValue.$gridSuffix }}
                                                </span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @break

            @default
                @if ($showControls)
                    <input
                        id="{{ $inputId }}"
                        type="text"
                        maxlength="{{ \App\Domains\Templates\Support\TemplateAnswerValidator::TEXT_MAX_LENGTH }}"
                        class="tpl-fillout-input @if(($hasError ?? false) && $isFillMode) is-invalid @endif"
                        @if ($isFillMode) wire:model.live.debounce.600ms="fillAnswers.{{ $fieldId }}" @endif
                        @disabled($isDisabled)
                    />
                @else
                    <div class="tpl-fillout-preview">{{ $previewText }}</div>
                @endif
        @endswitch

        @if ($isFillMode && ($hasError ?? false) && filled($errorMessage ?? null))
            <span class="tpl-fillout-error">{{ $errorMessage }}</span>
        @endif
    </div>
@endif
