@php
    $patient = $this->patient;
@endphp
@if ($patient)
    @include('filament.physio.patients.partials.subjective.clinical-body', ['patient' => $patient])
@endif
