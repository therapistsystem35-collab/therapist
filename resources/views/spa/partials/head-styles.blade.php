{{--
    React SPA <head> styles. Included by the SPA host view:
        @include('spa.partials.head-styles', ['panel' => 'physio'])
    Order: theme bootstrap (Physio / Patient) + FOUC gate, then the panel Vite sheet.
--}}
@php
    $panel = in_array($panel ?? null, ['admin', 'physio', 'patient'], true) ? $panel : 'physio';
@endphp
@if ($panel === 'physio')
    @include('spa.partials.physio-theme-bootstrap')
@elseif ($panel === 'patient')
    @include('spa.partials.patient-theme-bootstrap')
@endif
@include('spa.partials.css-gate-critical')
@vite("resources/js/spa/styles/{$panel}.css")
