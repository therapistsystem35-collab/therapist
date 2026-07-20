@props([
    'open' => false,
    'persistKey' => null,
    'forceOpen' => false,
])

@php
    $classes = \TailwindMerge\Laravel\Facades\TailwindMerge::merge(
        'group/collapsible',
        $attributes->get('class'),
    );
@endphp

<div
    x-data="{
        open: @js((bool) $open),
        persistKey: @js($persistKey),
        forceOpen: @js((bool) $forceOpen),
        init() {
            if (this.forceOpen) {
                this.open = true;
            } else if (this.persistKey) {
                try {
                    const stored = localStorage.getItem(this.persistKey);
                    if (stored === 'true' || stored === 'false') {
                        this.open = stored === 'true';
                    }
                } catch (e) {}
            }
            if (this.persistKey) {
                this.$watch('open', (value) => {
                    try {
                        localStorage.setItem(this.persistKey, value ? 'true' : 'false');
                    } catch (e) {}
                });
            }
        },
    }"
    x-bind:data-state="open ? 'open' : 'closed'"
    {{ $attributes->except('class')->merge(['class' => $classes]) }}
>
    {{ $slot }}
</div>
