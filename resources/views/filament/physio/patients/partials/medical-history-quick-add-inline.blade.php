@props([
    'wireClick',
    'label',
])

<button
    type="button"
    class="mh-quick-add-inline"
    wire:click="{{ $wireClick }}"
    aria-label="+ {{ $label }}"
>
    <span class="mh-quick-add-inline__plus" aria-hidden="true">+</span>
    <span>{{ $label }}</span>
</button>
