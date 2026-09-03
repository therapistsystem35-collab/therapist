@props([
    'locationTypeProperty',
    'locationIdProperty',
    'locationIdValue',
    'draftSaveMethod',
    'selectId',
    'locations',
    'locationTypeErrorKey',
    'locationIdErrorKey',
    'alpineLocationType' => null,
    'alpineLocationId' => null,
    'requiresClinicLocation' => true,
])

@php
    $sortedLocations = $locations->sortByDesc('is_default')->values();
    $hasMultipleClinics = $sortedLocations->count() > 1;
    $useAlpine = filled($alpineLocationType);
    $typeExpr = $useAlpine ? $alpineLocationType : 'locationType';
@endphp

<div
    class="tm-field"
    @unless ($useAlpine)
        x-data="{ locationType: @entangle($locationTypeProperty).live }"
    @endunless
>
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
                    x-bind:class="{ 'is-selected': {{ $typeExpr }} === @js($locationCase->value) }"
                    role="radio"
                    x-bind:aria-checked="{{ $typeExpr }} === @js($locationCase->value) ? 'true' : 'false'"
                >
                    <select
                        id="{{ $selectId }}"
                        @if ($useAlpine)
                            x-model="{{ $alpineLocationId }}"
                        @else
                            wire:model.live="{{ $locationIdProperty }}"
                        @endif
                        required
                        class="appt-loc-toggle__select @error($locationIdErrorKey) is-invalid @enderror"
                        aria-label="Select clinic location"
                        x-on:focus="{{ $typeExpr }} = @js($locationCase->value); typeof $root.{{ $draftSaveMethod }} === 'function' && $root.{{ $draftSaveMethod }}($wire)"
                        x-on:change="{{ $typeExpr }} = @js($locationCase->value); typeof $root.{{ $draftSaveMethod }} === 'function' && $root.{{ $draftSaveMethod }}($wire)"
                        x-on:click="{{ $typeExpr }} = @js($locationCase->value)"
                    >
                        @foreach ($sortedLocations as $location)
                            <option
                                value="{{ $location->id }}"
                                @selected(! $useAlpine && (string) $location->id === $locationIdValue)
                            >{{ $location->name }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <button
                    type="button"
                    class="tm-choice-btn appt-loc-toggle__btn appt-loc-toggle__btn--{{ $locationCase->value }}"
                    x-bind:class="{ 'is-selected': {{ $typeExpr }} === @js($locationCase->value) }"
                    x-on:click="{{ $typeExpr }} = @js($locationCase->value); typeof $root.{{ $draftSaveMethod }} === 'function' && $root.{{ $draftSaveMethod }}($wire)"
                    role="radio"
                    x-bind:aria-checked="{{ $typeExpr }} === @js($locationCase->value) ? 'true' : 'false'"
                >{{ $locationCase->label() }}</button>
            @endif
        @endforeach
    </div>
    @error($locationTypeErrorKey)
        <span class="tm-error">{{ $message }}</span>
    @enderror

    <div x-show="{{ $typeExpr }} === 'clinic' && @js($requiresClinicLocation) && @js($sortedLocations->isEmpty())" x-cloak>
        <p class="tm-hint tm-hint--compact appt-loc-toggle__empty-hint">
            No clinic locations yet. Add one in Settings &rarr; Appointment before booking a clinic appointment.
        </p>
    </div>
    @error($locationIdErrorKey)
        <span class="tm-error">{{ $message }}</span>
    @enderror
</div>
