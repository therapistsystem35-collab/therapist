{{--
    React SPA <head> styles (migration Phase 1.3). Included by the SPA host view (Phase 1.4):
        @include('spa.partials.head-styles', ['panel' => 'physio'])   // admin | physio | patient

    Reproduces today's panel <head> CSS order (docs/[09] Sweid/react-conversion/pages/_shared/css-load-order.md):
      1. critical inline CSS: theme bootstrap (Physio / Patient) + FOUC gate — same partials as the HEAD_START hooks
      2–3. base: Filament colors + Filament theme + Manrope + Filament root vars
      4. page CSS slot      ← lib/styles/usePageStyles inserts the page's <link>s here
      5. panel list
         bundles slot       ← lib/styles/usePageStyles inserts the style-registry bundles here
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
<meta name="tl-css-slot" content="page">
@vite("resources/js/spa/styles/{$panel}.css")
<meta name="tl-css-slot" content="bundles">
