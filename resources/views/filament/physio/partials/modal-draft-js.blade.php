@php
    $modalDraftJsPath = public_path('js/filament/filament/modal-draft.js');
    $modalDraftJsVer = is_file($modalDraftJsPath) ? (string) filemtime($modalDraftJsPath) : (string) time();
@endphp

{{--
    Inline (not @pushOnce) so the tag sits in page content at the include
    site. Pushed footer scripts race Alpine init on wire:navigate and leave
    theralinkModalDraftMixin undefined on first open.
--}}
@once('theralink-modal-draft-js')
<script data-navigate-once src="{{ asset('js/filament/filament/modal-draft.js') }}?v={{ $modalDraftJsVer }}"></script>
@endonce
