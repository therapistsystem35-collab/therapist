@props([
    'wireClick' => null,
    'section' => null,
    'label',
])

<button
    type="button"
    class="mh-quick-add-inline"
    @if ($section !== null)
        x-on:click="openMhAdd('{{ $section }}')"
    @else
        wire:click="{{ $wireClick }}"
    @endif
    aria-label="+ {{ $label }}"
>
    <span class="mh-quick-add-inline__plus" aria-hidden="true">+</span>
    <span>{{ $label }}</span>
</button>
