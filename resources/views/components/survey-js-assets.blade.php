@php
    $includeDesigner = $includeDesigner ?? false;
@endphp

<link href="{{ asset(config('vendor-assets.survey_js_css')) }}?v={{ filemtime(public_path(config('vendor-assets.survey_js_css'))) }}" rel="stylesheet">
<link href="{{ asset('css/filament/Physio/Pages/surveyjs-physio.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/surveyjs-physio.css')) }}" rel="stylesheet">

<script src="{{ asset(config('vendor-assets.survey_js_core')) }}?v={{ filemtime(public_path(config('vendor-assets.survey_js_core'))) }}" nonce="{{ $cspNonce ?? '' }}"></script>
<script src="{{ asset(config('vendor-assets.survey_js_ui')) }}?v={{ filemtime(public_path(config('vendor-assets.survey_js_ui'))) }}" nonce="{{ $cspNonce ?? '' }}"></script>
@php
    $surveyBuilderJs = public_path('js/filament/Physio/template-survey-preview.js');
@endphp
@if (file_exists($surveyBuilderJs))
    <script src="{{ asset('js/filament/Physio/template-survey-preview.js') }}?v={{ filemtime($surveyBuilderJs) }}" nonce="{{ $cspNonce ?? '' }}"></script>
@else
    @vite(['resources/js/filament/physio/template-survey-preview.js'])
@endif
