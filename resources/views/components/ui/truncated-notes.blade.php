@props([
    'text' => '',
])

<div
    class="mh-notes-preview"
    x-data="{
        notesOpen: false,
        overflow: false,
        checkOverflow() {
            const el = this.$refs.text;
            if (! el) {
                return;
            }

            if (this.notesOpen) {
                this.overflow = true;

                return;
            }

            this.overflow = el.scrollHeight > el.clientHeight + 1;
        },
    }"
    x-init="
        const measure = () => $nextTick(() => checkOverflow());
        measure();
        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(() => measure()).observe($refs.text);
        }
    "
>
    <p
        x-ref="text"
        class="mh-notes-preview__text"
        :class="{ 'is-expanded': notesOpen }"
    >{{ $text }}</p>
    <button
        type="button"
        class="mh-notes-toggle"
        x-show="overflow || notesOpen"
        x-cloak
        x-on:click="notesOpen = ! notesOpen; $nextTick(() => checkOverflow())"
        x-text="notesOpen ? 'Show less' : 'Show more'"
    ></button>
</div>
