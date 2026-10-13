{{-- One number input row of the Booking tab.
     Needs: $field (form key), $label, $min, $max, optional $suffix, $hint.
     The $hint is shown in the (i) icon next to the label, not under the field. --}}
@php
    $fieldId = 'bkset-'.$field;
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
        <input id="{{ $fieldId }}" type="number" inputmode="numeric" min="{{ $min }}" max="{{ $max }}" step="1" class="tm-input bkset__select" wire:model.live="form.{{ $field }}" @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif>
        @isset($suffix)
            <span id="{{ $fieldId }}-suffix" class="bkset__suffix">{{ $suffix }}</span>
        @endisset
    </div>
    @error($field)<span class="bkset__error" role="alert">{{ $message }}</span>@enderror
</div>
