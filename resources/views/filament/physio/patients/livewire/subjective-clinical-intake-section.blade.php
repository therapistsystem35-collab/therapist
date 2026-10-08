@php
    $patient = $this->patient;
@endphp
{{-- Unconditional single root so Livewire stamps wire:id here, not on an inner tag. --}}
<div>
    @if ($patient)
        @include('filament.physio.patients.partials.subjective.clinical-body', ['patient' => $patient])
    @endif
</div>
