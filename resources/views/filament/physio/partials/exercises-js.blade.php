@include('filament.physio.partials.modal-draft-js')

@php
    $exercisesJsPath = public_path('js/filament/filament/exercises.js');
    $exercisesJsVer = is_file($exercisesJsPath) ? (string) filemtime($exercisesJsPath) : (string) time();
@endphp

@pushOnce('scripts', 'theralink-exercises-js')
<script data-navigate-once src="{{ asset('js/filament/filament/exercises.js') }}?v={{ $exercisesJsVer }}"></script>
@endPushOnce
