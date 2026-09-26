@include('filament.physio.partials.modal-draft-js')

{{--
    exercises.js is loaded panel-wide (ui-prefs-script / HEAD_START) so SPA
    navigations never race Alpine. Keep modal-draft include here for pages
    that only pull this partial.
--}}
