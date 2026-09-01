@php
    $modalDraftJsPath = public_path('js/filament/filament/modal-draft.js');
    $modalDraftJsVer = is_file($modalDraftJsPath) ? (string) filemtime($modalDraftJsPath) : (string) time();
@endphp

@pushOnce('scripts', 'theralink-modal-draft-js')
<script data-navigate-once src="{{ asset('js/filament/filament/modal-draft.js') }}?v={{ $modalDraftJsVer }}"></script>
@endPushOnce
