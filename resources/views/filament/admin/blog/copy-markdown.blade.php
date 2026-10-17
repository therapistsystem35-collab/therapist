@php($statePath = $getStatePath())
<div
    class="blog-copy-md"
    x-data="{
        path: @js($statePath),
        template: @js(route('blog.media', ['postUuid' => 'POST_UUID', 'imageUuid' => 'IMAGE_UUID', 'variant' => 'hero'])),
        copied: false,
        get markdown() {
            const postUuid = $wire.data.uuid;
            const imageUuid = $wire.$get(this.path + '.uuid');
            const alt = ($wire.$get(this.path + '.alt') || '').replace(/[\]\r\n]/g, '');
            return '![' + alt + '](' + this.template.replace('POST_UUID', postUuid).replace('IMAGE_UUID', imageUuid) + ')';
        },
        async copy() {
            try { await navigator.clipboard.writeText(this.markdown); } catch (e) { return; }
            this.copied = true;
            setTimeout(() => (this.copied = false), 2000);
        },
    }"
>
    <x-filament::button type="button" size="sm" color="gray" icon="heroicon-o-clipboard-document" x-on:click="copy()">
        <span x-show="!copied">Copy Markdown</span>
        <span x-show="copied" x-cloak>Copied</span>
    </x-filament::button>
    <span class="sr-only" role="status" aria-live="polite" x-text="copied ? 'Markdown copied to the clipboard' : ''"></span>
</div>
