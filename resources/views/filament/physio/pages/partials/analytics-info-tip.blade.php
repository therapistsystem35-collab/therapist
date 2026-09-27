@props([
    'tipId',
    'label' => null,
    'class' => '',
    'bubbleClass' => '',
    'trigger' => true,
])

@if (! $trigger)
    <span id="{{ $tipId }}" role="tooltip" class="{{ trim('analytics-info-tip__bubble '.$bubbleClass) }}">
        {{ $slot }}
    </span>
@else
<span class="{{ trim('analytics-info-tip '.$class) }}">
    <button
        type="button"
        class="analytics-info-tip__trigger"
        aria-label="{{ $label }}"
        aria-describedby="{{ $tipId }}"
    >
        <x-ui.icon name="information-circle" class="analytics-info-tip__icon" aria-hidden="true" />
    </button>
    <span id="{{ $tipId }}" role="tooltip" class="{{ trim('analytics-info-tip__bubble '.$bubbleClass) }}">
        {{ $slot }}
    </span>
</span>
@endif
