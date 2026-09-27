@props([
    'id',
    'model',
    'value' => '',
    'buttonClass' => '',
    'placeholder' => 'Select time zone',
    'searchPlaceholder' => 'Search country or city',
])

@php
    $options = \App\Domains\Appointments\Support\TherapistTimezone::comboboxOptions();
    $selectedId = trim((string) $value) !== ''
        ? (string) $value
        : \App\Domains\Appointments\Support\TherapistTimezone::DEFAULT;
@endphp

<div
    id="{{ $id }}"
    class="timezone-select nationality-select"
    x-data="practiceTimezoneInput({
        wireModel: @js($model),
    })"
    @timezone-searchable-selected="selectTimezone($event.detail.option)"
>
    <x-timezone-searchable-select
        :options="$options"
        :selected-id="$selectedId"
        :wire-model="$model"
        :button-class="$buttonClass"
        :placeholder="$placeholder"
        :search-placeholder="$searchPlaceholder"
    />
</div>
