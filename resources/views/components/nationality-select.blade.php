@props([
    'id',
    'model',
    'value' => '',
    'buttonClass' => '',
    'placeholder' => 'Select nationality',
])

@php
    $options = \App\Domains\Patients\Support\NationalityHelper::options();
    $selectedIso = \App\Domains\Patients\Support\NationalityHelper::isoFor($value);
@endphp

<div
    id="{{ $id }}"
    class="nationality-select"
    x-data="nationalitySelect({
        wireModel: @js($model),
    })"
    @flag-searchable-selected="selectNationality($event.detail.option)"
>
    <x-flag-searchable-select
        :options="$options"
        :selected-iso="$selectedIso"
        :button-class="$buttonClass"
        :placeholder="$placeholder"
        :render-dial="false"
    />
</div>
