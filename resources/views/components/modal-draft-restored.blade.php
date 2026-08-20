@props([
    'prefix',
    'defaultMessage' => 'Restored unsaved changes',
])

<p
    {{ $attributes->merge(['class' => 'tm-modal-draft-restored']) }}
    x-show="{{ $prefix }}DraftRestored"
    x-cloak
    role="status"
>
    <span x-text="{{ $prefix }}DraftNote !== '' ? {{ $prefix }}DraftNote : @js($defaultMessage)"></span>
</p>
