@include('filament.physio.partials.modal-draft-js')

@php
    $exercisesJsPath = public_path('js/filament/filament/exercises.js');
    $exercisesJsVer = is_file($exercisesJsPath) ? (string) filemtime($exercisesJsPath) : (string) time();
@endphp

{{--
    Inline (not @pushOnce footer) so the tag is in page content on wire:navigate.
    Footer pushes race Alpine x-data and leave physioExercisesPage undefined → blank
    x-cloak grid + createSubmitting / editDraft ReferenceErrors.
--}}
@once('theralink-exercises-js')
<script data-navigate-once src="{{ asset('js/filament/filament/exercises.js') }}?v={{ $exercisesJsVer }}"></script>
@endonce
