{{--
    React SPA <head> styles (migration Phase 1.3). Included by the SPA host view (Phase 1.4):
        @include('spa.partials.head-styles', ['panel' => 'physio'])   // admin | physio | patient

    Panel <head> CSS. Page files and the old per-page bundles are imported by
    resources/js/spa/styles/{admin,physio,patient}.css, so this host has no page or bundle slot.
    Order: theme bootstrap (Physio / Patient) + FOUC gate, then the Vite base sheet, then the panel sheet.
--}}
@php
    $panel = in_array($panel ?? null, ['admin', 'physio', 'patient'], true) ? $panel : 'physio';
@endphp
@if ($panel === 'physio')
    @include('filament.physio.theme-bootstrap')
@elseif ($panel === 'patient')
    @include('filament.patient.theme-bootstrap')
@endif
@include('filament.shared.css-gate-critical')
@vite("resources/js/spa/styles/base/{$panel}.css")
@vite("resources/js/spa/styles/{$panel}.css")
