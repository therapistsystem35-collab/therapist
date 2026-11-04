@php
    $modalDraftJsPath = public_path('js/filament/filament/modal-draft.js');
    $modalDraftJsVer = is_file($modalDraftJsPath) ? (string) filemtime($modalDraftJsPath) : (string) time();
@endphp

{{--
    Rendered in <head> on every Physio page (PhysioPanelProvider HEAD_START).
    A blocking head script runs before Alpine starts on a full load, and being
    on every page means a wire:navigate entry never lands without it (Livewire
    skips data-navigate-once body scripts it did not see on the first load).
--}}
<script data-navigate-once src="{{ asset('js/filament/filament/modal-draft.js') }}?v={{ $modalDraftJsVer }}"></script>
