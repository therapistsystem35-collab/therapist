@php
    $geolocateJsPath = public_path('js/shared/geolocate.js');
    $geolocateJsVer = is_file($geolocateJsPath) ? (string) filemtime($geolocateJsPath) : (string) time();
@endphp

{{--
    Inline at the include site for the same reason as modal-draft-js: a pushed
    footer script can race Alpine init on wire:navigate.
--}}
@once('theralink-geolocate-js')
<script data-navigate-once src="{{ asset('js/shared/geolocate.js') }}?v={{ $geolocateJsVer }}"></script>
@endonce
