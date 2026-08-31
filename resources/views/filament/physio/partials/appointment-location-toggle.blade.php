@props([
    'locationTypeProperty',
    'locationIdProperty',
    'locationIdValue',
    'draftSaveMethod',
    'selectId',
    'locations',
    'locationTypeErrorKey',
    'locationIdErrorKey',
])

@php
    $sortedLocations = $locations->sortByDesc('is_default')->values();
    $hasMultipleClinics = $sortedLocations->count() > 1;
@endphp

<div class="tm-field" x-data="{ locationType: @entangle($locationTypeProperty).live }">
    <span class="tm-label">
        Location <span class="tm-required">*</span>
    </span>
    <div
        class="tm-type-grid appt-loc-toggle @error($locationTypeErrorKey) is-invalid @enderror"
        role="radiogroup"
        aria-label="Appointment location"
    >
        @foreach (\App\Domains\Appointments\Enums\AppointmentLocationType::cases() as $locationCase)
            @if ($locationCase === \App\Domains\Appointments\Enums\AppointmentLocationType::Clinic && $hasMultipleClinics)
                <div
                    class="tm-choice-btn appt-loc-toggle__btn appt-loc-toggle__btn--clinic appt-loc-toggle__btn--select"
                    x-bind:class="{ 'is-selected': locationType === @js($locationCase->value) }"
                    role="radio"
                    x-bind:aria-checked="locationType === @js($locationCase->value) ? 'true' : 'false'"
                >
                    <select
                        id="{{ $selectId }}"
                        wire:model.live="{{ $locationIdProperty }}"
                        required
                        class="appt-loc-toggle__select @error($locationIdErrorKey) is-invalid @enderror"
                        aria-label="Select clinic location"
                        x-on:focus="locationType = @js($locationCase->value); typeof $root.{{ $draftSaveMethod }} === 'function' && $root.{{ $draftSaveMethod }}($wire)"
                        x-on:change="locationType = @js($locationCase->value); typeof $root.{{ $draftSaveMethod }} === 'function' && $root.{{ $draftSaveMethod }}($wire)"
                        x-on:click="locationType = @js($locationCase->value)"
                    >
                        @foreach ($sortedLocations as $location)
                            <option
                                value="{{ $location->id }}"
                                @selected((string) $location->id === $locationIdValue)
                            >{{ $location->name }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <button
                    type="button"
                    class="tm-choice-btn appt-loc-toggle__btn appt-loc-toggle__btn--{{ $locationCase->value }}"
                    x-bind:class="{ 'is-selected': locationType === @js($locationCase->value) }"
                    x-on:click="locationType = @js($locationCase->value); typeof $root.{{ $draftSaveMethod }} === 'function' && $root.{{ $draftSaveMethod }}($wire)"
                    role="radio"
                    x-bind:aria-checked="locationType === @js($locationCase->value) ? 'true' : 'false'"
                >{{ $locationCase->label() }}</button>
            @endif
        @endforeach
    </div>
    @error($locationTypeErrorKey)
        <span class="tm-error">{{ $message }}</span>
    @enderror

    <div x-show="locationType === 'clinic' && @js($sortedLocations->isEmpty())" x-cloak>
        <p class="tm-hint tm-hint--compact appt-loc-toggle__empty-hint">
            No clinic locations yet. Add one in Settings &rarr; Appointment before booking a clinic appointment.
        </p>
    </div>
    @error($locationIdErrorKey)
        <span class="tm-error">{{ $message }}</span>
    @enderror
</div>
