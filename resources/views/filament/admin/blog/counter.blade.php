@php
    $unitLabel = $unit === 'words' ? 'words' : 'characters';
    $range = $min !== null ? "{$min} to {$max}" : "up to {$max}";
@endphp
<p
    class="blog-counter"
    x-data="{
        unit: @js($unit),
        min: @js($min),
        max: @js($max),
        get count() {
            const value = (@js($path).split('.').reduce((o, k) => (o ? o[k] : ''), $wire) ?? '').toString();
            if (this.unit === 'words') {
                const t = value.trim();
                return t === '' ? 0 : t.split(/\s+/).length;
            }
            return value.length;
        },
        get outside() {
            return this.count > 0 && ((this.min !== null && this.count < this.min) || (this.max !== null && this.count > this.max));
        },
    }"
    x-bind:class="outside ? 'blog-counter--warn' : ''"
    aria-live="polite"
>
    <span x-text="count"></span> {{ $unitLabel }} · aim for {{ $range }}<span x-show="outside" x-cloak> · outside the suggested range (you can still save)</span>
</p>
