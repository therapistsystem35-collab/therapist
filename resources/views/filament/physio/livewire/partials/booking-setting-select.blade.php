{{-- One plain-language dropdown row of the Booking tab.
     Needs: $field (form key), $label, $choices (list of value and label), optional $suffix, $hint, $model, $fieldId, $errorKey.
     The $hint is shown in the (i) icon next to the label, not under the field. --}}
@php
    $model = $model ?? 'form.'.$field;
    $fieldId = $fieldId ?? 'bkset-'.$field;
    $current = (string) data_get($this, $model);
    $describedBy = trim((isset($suffix) ? $fieldId.'-suffix ' : '').(isset($hint) ? $fieldId.'-info' : ''));
@endphp
<div class="bkset__opt">
    <span class="bkset__label-row">
        <label class="bkset__label" for="{{ $fieldId }}">{{ $label }}</label>
        @isset($hint)
            @include('filament.physio.livewire.partials.booking-info', ['id' => $fieldId.'-info', 'label' => $label, 'text' => $hint])
        @endisset
    </span>
    <div class="bkset__opt-control">
        <select id="{{ $fieldId }}" class="tm-input bkset__select" wire:model.live="{{ $model }}" @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif>
            @foreach ($choices as $choice)
                <option value="{{ $choice['value'] }}" @selected($current === $choice['value'])>{{ $choice['label'] }}</option>
            @endforeach
        </select>
        @isset($suffix)
            <span id="{{ $fieldId }}-suffix" class="bkset__suffix">{{ $suffix }}</span>
        @endisset
    </div>
    @error($errorKey ?? $field)<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
</div>
