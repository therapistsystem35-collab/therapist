{{-- One plain-language dropdown row of the Booking tab.
     Needs: $field (form key), $label, $choices (list of value and label), optional $suffix, $hint, $model, $fieldId, $errorKey. --}}
@php
    $model = $model ?? 'form.'.$field;
    $fieldId = $fieldId ?? 'bkset-'.$field;
    $current = (string) data_get($this, $model);
@endphp
<div class="bkset__opt">
    <label class="bkset__label" for="{{ $fieldId }}">{{ $label }}</label>
    <div class="bkset__opt-control">
        <select id="{{ $fieldId }}" class="tm-input bkset__select" wire:model.live="{{ $model }}" aria-describedby="@isset($suffix){{ $fieldId }}-suffix @endisset @isset($hint){{ $fieldId }}-hint @endisset">
            @foreach ($choices as $choice)
                <option value="{{ $choice['value'] }}" @selected($current === $choice['value'])>{{ $choice['label'] }}</option>
            @endforeach
        </select>
        @isset($suffix)
            <span id="{{ $fieldId }}-suffix" class="bkset__suffix">{{ $suffix }}</span>
        @endisset
    </div>
    @isset($hint)
        <span id="{{ $fieldId }}-hint" class="bkset__hint">{{ $hint }}</span>
    @endisset
    @error($errorKey ?? $field)<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
</div>
